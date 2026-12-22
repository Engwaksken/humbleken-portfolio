import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../../core/router/routes.dart';
import '../../../core/utils/validators.dart';
import '../../../core/widgets/form_widgets.dart';
import '../../../core/widgets/layout.dart';
import '../data/auth_repository.dart';

class SignInView extends ConsumerStatefulWidget {
  const SignInView({super.key});

  @override
  ConsumerState<SignInView> createState() => _SignInViewState();
}

class _SignInViewState extends ConsumerState<SignInView> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _code = TextEditingController();
  final _errors = ServerErrors();
  bool _busy = false;

  /// Set once the password is accepted for a staff account.
  TwoFactorRequired? _twoFactor;
  bool _emailing = false;
  String? _codeNotice;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _code.dispose();
    _errors.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    _errors.clear();
    if (!(_formKey.currentState?.validate() ?? false)) return;
    setState(() => _busy = true);
    try {
      final secondStep = await ref
          .read(authControllerProvider.notifier)
          .signIn(email: _email.text, password: _password.text, code: _twoFactor == null ? null : _code.text.trim());
      if (secondStep == null) {
        TextInput.finishAutofillContext();
      } else if (mounted) {
        setState(() => _twoFactor = secondStep);
        // With no authenticator app set up, an emailed code is the only way in.
        if (!secondStep.authenticatorApp) await _emailCode();
      }
    } on ApiException catch (e) {
      _errors.apply(e);
    } catch (e) {
      _errors.setMessage(ApiException.messageOf(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _emailCode() async {
    _errors.clear();
    setState(() {
      _emailing = true;
      _codeNotice = null;
    });
    try {
      final message = await ref
          .read(authRepositoryProvider)
          .emailTwoFactorCode(email: _email.text, password: _password.text);
      if (mounted) setState(() => _codeNotice = message);
    } on ApiException catch (e) {
      if (mounted) _errors.apply(e);
    } catch (e) {
      if (mounted) _errors.setMessage(ApiException.messageOf(e));
    } finally {
      if (mounted) setState(() => _emailing = false);
    }
  }

  void _startAgain() {
    _errors.clear();
    _code.clear();
    _password.clear();
    setState(() {
      _twoFactor = null;
      _codeNotice = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final twoFactor = _twoFactor;
    return twoFactor == null ? _passwordStep(context) : _codeStep(context, twoFactor);
  }

  Widget _errorMessage() => ListenableBuilder(
    listenable: _errors,
    builder: (context, _) => _errors.message() == null
        ? const SizedBox.shrink()
        : Padding(
            padding: const EdgeInsets.only(bottom: 16),
            child: FormStatusMessage(message: _errors.message()!),
          ),
  );

  Widget _codeStep(BuildContext context, TwoFactorRequired twoFactor) {
    final theme = Theme.of(context);
    return BrandedPageBody(
      // Its own scroll position, so this step starts at the top.
      key: const ValueKey('code-step'),
      maxWidth: 520,
      header: const GradientHeader(
        eyebrow: 'Staff',
        title: 'One more step',
        intro: 'Staff accounts are protected with two-factor authentication.',
      ),
      children: [
        SurfaceCard(
          padding: const EdgeInsets.all(22),
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Semantics(header: true, child: Text('Enter your code', style: theme.textTheme.titleLarge)),
                const SizedBox(height: 8),
                Text(
                  twoFactor.authenticatorApp
                      ? 'Use the 6-digit code from your authenticator app, or one of your recovery codes.'
                      : 'Use the 6-digit code sent to your email address.',
                ),
                const SizedBox(height: 18),
                _errorMessage(),
                if (_codeNotice != null) ...[
                  FormStatusMessage(message: _codeNotice!, isError: false),
                  const SizedBox(height: 16),
                ],
                ApiTextField(
                  // A new field, so it does not inherit the state of the email field.
                  key: const ValueKey('code'),
                  controller: _code,
                  field: 'code',
                  label: 'Code',
                  errors: _errors,
                  validator: requiredField('code'),
                  // Recovery codes contain letters.
                  keyboardType: TextInputType.visiblePassword,
                  textInputAction: TextInputAction.done,
                  autofillHints: const [AutofillHints.oneTimeCode],
                ),
                const SizedBox(height: 20),
                SubmitButton(label: 'Continue', busy: _busy, onPressed: _submit),
                const SizedBox(height: 8),
                Wrap(
                  alignment: WrapAlignment.spaceBetween,
                  children: [
                    if (twoFactor.email)
                      TextButton(
                        onPressed: _emailing ? null : _emailCode,
                        child: Text(
                          _emailing
                              ? 'Sending…'
                              : _codeNotice == null
                              ? 'Email me a code'
                              : 'Send another code',
                        ),
                      ),
                    TextButton(onPressed: _startAgain, child: const Text('Use another account')),
                  ],
                ),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _passwordStep(BuildContext context) {
    final theme = Theme.of(context);
    return BrandedPageBody(
      maxWidth: 520,
      header: const GradientHeader(
        eyebrow: 'Account',
        title: 'Welcome back',
        intro: 'Sign in to open support tickets, follow replies and get help faster.',
      ),
      children: [
        SurfaceCard(
          padding: const EdgeInsets.all(22),
          child: Form(
            key: _formKey,
            child: AutofillGroup(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Semantics(header: true, child: Text('Sign in', style: theme.textTheme.titleLarge)),
                  const SizedBox(height: 18),
                  _errorMessage(),
                  ApiTextField(
                    controller: _email,
                    field: 'email',
                    label: 'Email',
                    errors: _errors,
                    validator: emailValidator,
                    keyboardType: TextInputType.emailAddress,
                    autofillHints: const [AutofillHints.email, AutofillHints.username],
                  ),
                  const SizedBox(height: 16),
                  ApiTextField(
                    controller: _password,
                    field: 'password',
                    label: 'Password',
                    errors: _errors,
                    validator: requiredField('password'),
                    obscureText: true,
                    textInputAction: TextInputAction.done,
                    autofillHints: const [AutofillHints.password],
                  ),
                  const SizedBox(height: 20),
                  SubmitButton(label: 'Sign in', busy: _busy, onPressed: _submit),
                  const SizedBox(height: 8),
                  Align(
                    alignment: Alignment.centerLeft,
                    child: TextButton(
                      onPressed: () => context.push(Routes.forgotPassword),
                      child: const Text('Forgot your password?'),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
        const SizedBox(height: 16),
        SurfaceCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  const IconBadge(icon: Icons.person_add_alt_1_rounded, size: 44),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('New here?', style: theme.textTheme.titleMedium),
                        Text('Create a free account to get support.', style: theme.textTheme.bodySmall),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              OutlinedButton(onPressed: () => context.push(Routes.register), child: const Text('Create an account')),
            ],
          ),
        ),
      ],
    );
  }
}
