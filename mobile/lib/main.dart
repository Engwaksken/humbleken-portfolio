import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app.dart';
import 'core/auth/token_store.dart';
import 'core/push/push_messaging.dart';
import 'features/feed/data/saved_items.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // Read the saved token before the first frame so a signed-in user does not
  // briefly see the sign-in form.
  final tokenStore = SecureTokenStore();
  final token = await tokenStore.read();

  final savedStore = PreferencesSavedStore();
  final saved = await savedStore.read();

  // Firebase push notifications (Android). Null when unavailable; the app works without it.
  final push = await FirebasePushMessaging.initialize();

  runApp(
    ProviderScope(
      // Screens show explicit "Try again" buttons, so disable Riverpod's
      // automatic retry of failed providers.
      retry: (_, _) => null,
      overrides: [
        tokenStoreProvider.overrideWithValue(tokenStore),
        initialTokenProvider.overrideWithValue(token),
        savedStoreProvider.overrideWithValue(savedStore),
        initialSavedProvider.overrideWithValue(saved),
        if (push != null) pushMessagingProvider.overrideWithValue(push),
      ],
      child: const PortfolioApp(),
    ),
  );
}
