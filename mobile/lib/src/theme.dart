import 'package:flutter/material.dart';

const _indigo = Color(0xFF4338CA);
const _coral = Color(0xFFF26B5B);

ThemeData buildTheme(Brightness brightness) {
  final base = ColorScheme.fromSeed(seedColor: _indigo, brightness: brightness);
  final scheme = base.copyWith(
    primary: brightness == Brightness.light ? const Color(0xFF3730A3) : const Color(0xFFC7D2FE),
    onPrimary: brightness == Brightness.light ? Colors.white : const Color(0xFF1E1B4B),
    tertiary: _coral,
    onTertiary: Colors.white,
  );
  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: brightness == Brightness.light ? const Color(0xFFF8F8FC) : const Color(0xFF12121A),
    appBarTheme: const AppBarTheme(centerTitle: false),
    cardTheme: CardThemeData(
      elevation: 0,
      color: scheme.surfaceContainerLow,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: BorderSide(color: scheme.outlineVariant),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(border: OutlineInputBorder(borderRadius: BorderRadius.circular(12))),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(48)),
    ),
  );
}
