import 'package:flutter/material.dart';

import '../../l10n/app_localizations.dart';
import 'account_screen.dart';
import 'blocks_screen.dart';
import 'clients_screen.dart';
import 'schedule_screen.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final l = AppLocalizations.of(context);
    const pages = [ScheduleScreen(), ClientsScreen(), BlocksScreen(), AccountScreen()];
    return Scaffold(
      body: IndexedStack(index: _index, children: pages),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: [
          NavigationDestination(icon: const Icon(Icons.calendar_today_outlined), label: l.navSchedule),
          NavigationDestination(icon: const Icon(Icons.people_outline), label: l.navClients),
          NavigationDestination(icon: const Icon(Icons.block_outlined), label: l.navBlocks),
          NavigationDestination(icon: const Icon(Icons.person_outline), label: l.navAccount),
        ],
      ),
    );
  }
}
