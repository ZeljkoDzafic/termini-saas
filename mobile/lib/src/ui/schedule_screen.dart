import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';

import '../../l10n/app_localizations.dart';
import '../api/models.dart';
import '../state/providers.dart';
import 'appointment_detail_screen.dart';
import 'widgets.dart';

class ScheduleScreen extends ConsumerWidget {
  const ScheduleScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = AppLocalizations.of(context);
    final date = ref.watch(scheduleDateProvider);
    final schedule = ref.watch(scheduleProvider);
    final locations = ref.watch(locationsProvider);
    final mine = ref.watch(onlyMineProvider);
    final selectedLoc = ref.watch(selectedLocationProvider);
    final locale = Localizations.localeOf(context).toString();
    final isToday = formatDate(date) == formatDate(DateTime.now());

    return Scaffold(
      appBar: AppBar(title: Text(l.navSchedule)),
      body: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(8, 4, 8, 0),
          child: Row(children: [
            IconButton(
              icon: const Icon(Icons.chevron_left),
              onPressed: () => ref.read(scheduleDateProvider.notifier).state = date.subtract(const Duration(days: 1)),
            ),
            Expanded(
              child: TextButton(
                onPressed: () async {
                  final picked = await showDatePicker(
                    context: context,
                    helpText: l.pickDate,
                    initialDate: date,
                    firstDate: DateTime(2020),
                    lastDate: DateTime(2100),
                  );
                  if (picked != null) ref.read(scheduleDateProvider.notifier).state = picked;
                },
                child: Text(
                  '${isToday ? '${l.today}, ' : ''}${DateFormat.yMMMEd(locale).format(date)}',
                  textAlign: TextAlign.center,
                ),
              ),
            ),
            IconButton(
              icon: const Icon(Icons.chevron_right),
              onPressed: () => ref.read(scheduleDateProvider.notifier).state = date.add(const Duration(days: 1)),
            ),
          ]),
        ),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Row(children: [
            Expanded(
              child: locations.when(
                data: (locs) => locs.isEmpty
                    ? Text(l.noLocations)
                    : DropdownButtonFormField<String>(
                        isExpanded: true,
                        initialValue: locs.any((x) => x.id == (selectedLoc ?? schedule.valueOrNull?.locationId))
                            ? (selectedLoc ?? schedule.valueOrNull?.locationId)
                            : null,
                        decoration: InputDecoration(labelText: l.location, isDense: true),
                        items: [for (final x in locs) DropdownMenuItem(value: x.id, child: Text(x.name, overflow: TextOverflow.ellipsis))],
                        onChanged: (v) => ref.read(selectedLocationProvider.notifier).state = v,
                      ),
                loading: () => const LinearProgressIndicator(),
                error: (e, _) => TextButton(onPressed: () => ref.invalidate(locationsProvider), child: Text(l.retry)),
              ),
            ),
            const SizedBox(width: 12),
            FilterChip(
              label: Text(l.onlyMine),
              selected: mine,
              onSelected: (v) => ref.read(onlyMineProvider.notifier).state = v,
            ),
          ]),
        ),
        const SizedBox(height: 8),
        Expanded(
          child: schedule.when(
            loading: () => const Center(child: CircularProgressIndicator()),
            error: (e, _) => ErrorView(error: e, onRetry: () => ref.invalidate(scheduleProvider)),
            data: (day) => RefreshIndicator(
              onRefresh: () async => ref.refresh(scheduleProvider.future),
              child: day.appointments.isEmpty
                  ? ListView(children: [
                      const SizedBox(height: 80),
                      EmptyView(icon: Icons.event_busy_outlined, message: l.scheduleEmpty),
                    ])
                  : ListView.separated(
                      padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
                      itemCount: day.appointments.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 8),
                      itemBuilder: (c, i) => _AppointmentCard(a: day.appointments[i]),
                    ),
            ),
          ),
        ),
      ]),
    );
  }
}

class _AppointmentCard extends ConsumerWidget {
  const _AppointmentCard({required this.a});
  final Appointment a;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l = AppLocalizations.of(context);
    final tt = Theme.of(context).textTheme;
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => AppointmentDetailScreen(appointment: a))),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(children: [
            SizedBox(
              width: 64,
              child: Text(a.startClock ?? '--:--', style: tt.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
            ),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(a.patientName ?? l.unnamedClient, style: tt.titleSmall),
                if (a.service != null) Text(a.service!, style: tt.bodyMedium),
                if (a.provider != null)
                  Text(a.provider!, style: tt.bodySmall?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant)),
              ]),
            ),
            Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
              StatusChip(status: a.status),
              if (a.hasCriticalAlert)
                Padding(
                  padding: const EdgeInsets.only(top: 6),
                  child: Icon(Icons.priority_high, size: 18, color: Theme.of(context).colorScheme.tertiary),
                ),
            ]),
          ]),
        ),
      ),
    );
  }
}
