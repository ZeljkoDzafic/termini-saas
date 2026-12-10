import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../l10n/app_localizations.dart';
import 'state/providers.dart';
import 'theme.dart';
import 'ui/home_shell.dart';
import 'ui/login_screen.dart';
import 'ui/org_picker_screen.dart';
import 'ui/widgets.dart';

class NadjiTerminApp extends StatelessWidget {
  const NadjiTerminApp({super.key, this.locale});

  /// Za testove; u produkciji se prati jezik uredjaja.
  final Locale? locale;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      onGenerateTitle: (c) => AppLocalizations.of(c).appName,
      theme: buildTheme(Brightness.light),
      darkTheme: buildTheme(Brightness.dark),
      themeMode: ThemeMode.system,
      locale: locale,
      localizationsDelegates: const [
        AppLocalizations.delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      supportedLocales: AppLocalizations.supportedLocales,
      home: const AuthGate(),
    );
  }
}

/// Prijava -> izbor organizacije -> glavni ekran.
class AuthGate extends ConsumerWidget {
  const AuthGate({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authProvider);
    switch (auth.status) {
      case AuthStatus.unknown:
        return const Scaffold(body: Center(child: CircularProgressIndicator()));
      case AuthStatus.unauthenticated:
        return LoginScreen(sessionExpired: auth.expired);
      case AuthStatus.authenticated:
        final engagements = ref.watch(engagementsProvider);
        final active = ref.watch(activeOrgProvider);
        return engagements.when(
          loading: () => const Scaffold(body: Center(child: CircularProgressIndicator())),
          error: (e, _) => Scaffold(
            body: ErrorView(error: e, onRetry: () => ref.invalidate(engagementsProvider)),
          ),
          data: (_) => active == null ? const OrgPickerScreen() : const HomeShell(),
        );
    }
  }
}
