import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/api_exception.dart';
import '../../../core/auth/token_store.dart';
import '../../../core/config/app_config.dart';
import '../../../core/push/push_registrar.dart';
import '../../../core/utils/json.dart';

class AppUser {
  const AppUser({
    required this.id,
    required this.name,
    required this.email,
    required this.emailVerified,
    this.role = 'customer',
    this.roleLabel = 'Customer',
    this.canManageRequests = false,
    this.canManageContent = false,
    this.notificationPreferences = const {},
  });

  final int id;
  final String name;
  final String email;
  final bool emailVerified;

  /// `customer`, or a staff role: `administrator`, `editor` or `support`.
  final String role;
  final String roleLabel;

  /// Enquiries, appointment requests and support tickets.
  final bool canManageRequests;

  /// Articles and projects.
  final bool canManageContent;

  bool get isStaff => role != 'customer';

  /// `{event: {channel: on}}`, e.g. `{"ticket_reply": {"mail": true, "app": false}}`.
  /// Missing values mean "on".
  final Map<String, Map<String, bool>> notificationPreferences;

  static const _customerEvents = {
    'ticket_reply': 'Replies to my support tickets',
    'booking_update': 'Updates to my appointment requests',
  };

  static const _requestEvents = {
    'enquiry': 'New enquiries',
    'booking': 'New appointment requests',
    'ticket': 'Support ticket activity',
  };

  /// Events this user can choose notifications for, with their labels.
  Map<String, String> get notificationEvents => switch (this) {
    AppUser(canManageRequests: true) => _requestEvents,
    AppUser(isStaff: true) => const {},
    _ => _customerEvents,
  };

  bool wantsNotification(String event, String channel) => notificationPreferences[event]?[channel] ?? true;

  /// Whether the customer is emailed when I reply to one of their tickets.
  bool get ticketReplyEmails => wantsNotification('ticket_reply', 'mail');

  factory AppUser.fromJson(Json json) => AppUser(
    id: asInt(json['id']),
    name: asString(json['name']),
    email: asString(json['email']),
    emailVerified: asBool(json['email_verified']),
    role: asString(json['role'], 'customer'),
    roleLabel: asString(json['role_label'], 'Customer'),
    canManageRequests: asBool(json['can_manage_requests']),
    canManageContent: asBool(json['can_manage_content']),
    notificationPreferences: {
      for (final entry in asMap(json['notification_preferences']).entries)
        entry.key: {for (final channel in asMap(entry.value).entries) channel.key: asBool(channel.value, true)},
    },
  );
}

/// What the server answers to a sign-in attempt.
sealed class SignInResult {
  const SignInResult();
}

/// The password is right, but staff must also enter a two-factor code.
class TwoFactorRequired extends SignInResult {
  const TwoFactorRequired({required this.authenticatorApp, required this.email});

  final bool authenticatorApp;
  final bool email;
}

class AuthResult extends SignInResult {
  const AuthResult({required this.token, required this.user});
  final String token;
  final AppUser user;

  factory AuthResult.fromJson(Json json) {
    final token = asStringOrNull(json['token']);
    if (token == null) throw const ApiException('The server did not return a sign-in token.');
    return AuthResult(token: token, user: AppUser.fromJson(asMap(json['user'])));
  }
}

class AuthRepository {
  AuthRepository(this._api);
  final ApiClient _api;

  /// Staff get [TwoFactorRequired] until they also send a [code].
  Future<SignInResult> login({required String email, required String password, String? code}) async {
    final json = await _api.post(
      'auth/login',
      data: {'email': email.trim(), 'password': password, 'device_name': platformDeviceName(), 'code': ?code},
    );
    final twoFactor = asMapOrNull(json['two_factor']);
    if (twoFactor != null) {
      final methods = asStringList(twoFactor['methods']);
      return TwoFactorRequired(authenticatorApp: methods.contains('app'), email: methods.contains('email'));
    }
    return AuthResult.fromJson(json);
  }

  Future<String> emailTwoFactorCode({required String email, required String password}) async {
    final json = await _api.post('auth/two-factor-code', data: {'email': email.trim(), 'password': password});
    return asStringOrNull(json['message']) ?? 'A sign-in code has been sent to your email address.';
  }

  Future<AuthResult> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
  }) async {
    final json = await _api.post(
      'auth/register',
      data: {
        'name': name.trim(),
        'email': email.trim(),
        'password': password,
        'password_confirmation': passwordConfirmation,
        'device_name': platformDeviceName(),
      },
    );
    return AuthResult.fromJson(json);
  }

  Future<String> forgotPassword(String email) async {
    final json = await _api.post('auth/forgot-password', data: {'email': email.trim()});
    return asStringOrNull(json['message']) ??
        'If an account exists for that email, a password reset link has been sent to it.';
  }

  Future<AppUser> currentUser() async {
    final json = await _api.get('auth/user');
    return AppUser.fromJson(asMap(json['data']));
  }

  /// Turns one notification channel ("mail" or "app") on or off for one event.
  Future<AppUser> updateNotificationPreference(String event, String channel, bool enabled) async {
    final json = await _api.put(
      'auth/notification-preferences',
      data: {
        'notification_preferences': {
          event: {channel: enabled},
        },
      },
    );
    return AppUser.fromJson(asMap(json['data']));
  }

  Future<String> resendVerification() async {
    final json = await _api.post('auth/email/verification-notification');
    return asStringOrNull(json['message']) ?? 'A new verification link has been sent to your email address.';
  }

  Future<void> logout() => _api.post('auth/logout');

  /// Permanently deletes the account and its data on the server.
  Future<void> deleteAccount(String password) => _api.delete('auth/account', data: {'password': password});
}

final authRepositoryProvider = Provider<AuthRepository>((ref) => AuthRepository(ref.watch(apiClientProvider)));

/// The signed-in user, or null when signed out. Rebuilds whenever the token
/// changes, so clearing the token (sign-out or a 401) signs the user out.
class AuthController extends AsyncNotifier<AppUser?> {
  @override
  Future<AppUser?> build() async {
    final token = ref.watch(authTokenProvider);
    if (token == null) return null;
    return ref.read(authRepositoryProvider).currentUser();
  }

  /// Returns the second step when a two-factor code is needed, or null once signed in.
  Future<TwoFactorRequired?> signIn({required String email, required String password, String? code}) async {
    final result = await ref.read(authRepositoryProvider).login(email: email, password: password, code: code);
    switch (result) {
      case TwoFactorRequired():
        return result;
      case AuthResult(:final token):
        await ref.read(authTokenProvider.notifier).set(token);
        return null;
    }
  }

  Future<void> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
  }) async {
    final result = await ref
        .read(authRepositoryProvider)
        .register(name: name, email: email, password: password, passwordConfirmation: passwordConfirmation);
    await ref.read(authTokenProvider.notifier).set(result.token);
  }

  /// Re-fetches `/auth/user`, e.g. after verifying the email address.
  Future<void> refreshUser() async {
    ref.invalidateSelf();
    await future;
  }

  /// Saves one notification choice and updates the signed-in user.
  Future<void> setNotificationPreference(String event, String channel, bool enabled) async {
    final user = await ref.read(authRepositoryProvider).updateNotificationPreference(event, channel, enabled);
    state = AsyncData(user);
  }

  /// Deletes the account on the server, then forgets the (now revoked) token.
  Future<void> deleteAccount(String password) async {
    await ref.read(authRepositoryProvider).deleteAccount(password);
    await ref.read(pushRegistrarProvider.notifier).forgetLocally();
    await ref.read(authTokenProvider.notifier).clear();
  }

  Future<void> signOut() async {
    // Stop notifications to this phone while the API token still works.
    await ref.read(pushRegistrarProvider.notifier).unregister();
    try {
      await ref.read(authRepositoryProvider).logout();
    } catch (_) {
      // Revoking server-side is best effort; the local token goes regardless.
    }
    await ref.read(authTokenProvider.notifier).clear();
  }
}

final authControllerProvider = AsyncNotifierProvider<AuthController, AppUser?>(AuthController.new);
