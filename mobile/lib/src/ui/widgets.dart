import 'package:flutter/material.dart';

import '../../l10n/app_localizations.dart';
import '../api/models.dart';
import 'errors.dart';

class ErrorView extends StatelessWidget {
  const ErrorView({super.key, required this.error, required this.onRetry});

  final Object error;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    final l = AppLocalizations.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Icon(Icons.cloud_off_outlined, size: 48, color: Theme.of(context).colorScheme.outline),
          const SizedBox(height: 12),
          Text(errorMessage(l, error), textAlign: TextAlign.center),
          const SizedBox(height: 16),
          OutlinedButton(onPressed: onRetry, child: Text(l.retry)),
        ]),
      ),
    );
  }
}

class EmptyView extends StatelessWidget {
  const EmptyView({super.key, required this.icon, required this.message});

  final IconData icon;
  final String message;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Icon(icon, size: 48, color: Theme.of(context).colorScheme.outline),
          const SizedBox(height: 12),
          Text(message, textAlign: TextAlign.center),
        ]),
      ),
    );
  }
}

void showSnack(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));
}

Future<bool> askConfirm(BuildContext context, {required String title, required String body}) async {
  final l = AppLocalizations.of(context);
  final r = await showDialog<bool>(
    context: context,
    builder: (c) => AlertDialog(
      title: Text(title),
      content: Text(body),
      actions: [
        TextButton(onPressed: () => Navigator.pop(c, false), child: Text(l.dismiss)),
        FilledButton(
          style: FilledButton.styleFrom(minimumSize: const Size(0, 40)),
          onPressed: () => Navigator.pop(c, true),
          child: Text(l.proceed),
        ),
      ],
    ),
  );
  return r ?? false;
}

String statusLabel(AppLocalizations l, String status) => switch (status) {
      'requested' => l.statusRequested,
      'held' => l.statusHeld,
      'confirmed' => l.statusConfirmed,
      'checked_in' => l.statusCheckedIn,
      'in_progress' => l.statusInProgress,
      'completed' => l.statusCompleted,
      'cancelled' => l.statusCancelled,
      _ => status,
    };

class StatusChip extends StatelessWidget {
  const StatusChip({super.key, required this.status});
  final String status;

  @override
  Widget build(BuildContext context) {
    final cs = Theme.of(context).colorScheme;
    final (bg, fg) = switch (status) {
      'requested' => (cs.tertiaryContainer, cs.onTertiaryContainer),
      'confirmed' || 'checked_in' || 'in_progress' => (cs.primaryContainer, cs.onPrimaryContainer),
      'cancelled' => (cs.errorContainer, cs.onErrorContainer),
      _ => (cs.surfaceContainerHighest, cs.onSurfaceVariant),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(20)),
      child: Text(statusLabel(AppLocalizations.of(context), status),
          style: Theme.of(context).textTheme.labelMedium?.copyWith(color: fg)),
    );
  }
}

String timeRange(Appointment a) {
  final s = a.startClock;
  final e = a.endClock;
  if (s == null) return '';
  return e == null ? s : '$s - $e';
}
