import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../l10n/app_localizations.dart';
import '../api/api_exception.dart';
import '../api/models.dart';
import '../state/providers.dart';
import 'errors.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key, this.sessionExpired = false});
  final bool sessionExpired;

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _code = TextEditingController();
  String? _loginToken;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    final l = AppLocalizations.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final api = ref.read(apiProvider);
      final LoginResult r = _loginToken == null
          ? await api.login(_email.text.trim(), _password.text)
          : await api.verifyOtp(_loginToken!, _code.text.trim());
      if (r.otpRequired) {
        setState(() {
          _loginToken = r.loginToken;
          _busy = false;
        });
        return;
      }
      await ref.read(authProvider.notifier).completeLogin(r.token!);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = e.kind == ApiErrorKind.unauthorized
            ? (_loginToken == null ? l.invalidCredentials : l.invalidCode)
            : errorMessage(l, e);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = AppLocalizations.of(context);
    final cs = Theme.of(context).colorScheme;
    final otp = _loginToken != null;
    final host = Uri.tryParse(ref.watch(baseUrlProvider))?.host ?? '';
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Form(
                key: _form,
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Icon(Icons.event_available, size: 56, color: cs.primary),
                  const SizedBox(height: 12),
                  Text(l.appName, textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineMedium),
                  const SizedBox(height: 4),
                  Text(otp ? l.otpHint : l.loginSubtitle,
                      textAlign: TextAlign.center, style: TextStyle(color: cs.onSurfaceVariant)),
                  const SizedBox(height: 24),
                  if (widget.sessionExpired && !otp && _error == null)
                    _Banner(text: l.sessionExpired, color: cs.tertiaryContainer, onColor: cs.onTertiaryContainer),
                  if (_error != null) _Banner(text: _error!, color: cs.errorContainer, onColor: cs.onErrorContainer),
                  if (!otp) ...[
                    TextFormField(
                      controller: _email,
                      keyboardType: TextInputType.emailAddress,
                      autofillHints: const [AutofillHints.username],
                      decoration: InputDecoration(labelText: l.email),
                      validator: (v) => (v == null || v.trim().isEmpty) ? l.fieldRequired : null,
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _password,
                      obscureText: true,
                      autofillHints: const [AutofillHints.password],
                      decoration: InputDecoration(labelText: l.password),
                      validator: (v) => (v == null || v.isEmpty) ? l.fieldRequired : null,
                      onFieldSubmitted: (_) => _submit(),
                    ),
                  ] else
                    TextFormField(
                      controller: _code,
                      keyboardType: TextInputType.number,
                      autofillHints: const [AutofillHints.oneTimeCode],
                      decoration: InputDecoration(labelText: l.otpCode),
                      validator: (v) => (v == null || v.trim().isEmpty) ? l.fieldRequired : null,
                      onFieldSubmitted: (_) => _submit(),
                    ),
                  const SizedBox(height: 20),
                  FilledButton(
                    onPressed: _busy ? null : _submit,
                    child: _busy
                        ? const SizedBox(height: 20, width: 20, child: CircularProgressIndicator(strokeWidth: 2))
                        : Text(otp ? l.verify : l.signIn),
                  ),
                  if (otp)
                    TextButton(
                      onPressed: _busy ? null : () => setState(() {
                            _loginToken = null;
                            _error = null;
                            _code.clear();
                          }),
                      child: Text(l.back),
                    ),
                  const SizedBox(height: 24),
                  Text(l.serverLabel(host),
                      textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodySmall),
                ]),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Banner extends StatelessWidget {
  const _Banner({required this.text, required this.color, required this.onColor});
  final String text;
  final Color color;
  final Color onColor;

  @override
  Widget build(BuildContext context) => Container(
        margin: const EdgeInsets.only(bottom: 16),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(12)),
        child: Text(text, style: TextStyle(color: onColor)),
      );
}
