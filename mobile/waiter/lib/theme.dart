import 'package:material_ui/material_ui.dart';

/// The same primary colour as the web design system (resources/js/ui/tokens/tokens.css).
const nuqtaPrimary = Color(0xFF2340D9);
const nuqtaSuccess = Color(0xFF15803D);
const nuqtaWarning = Color(0xFFB45309);

ThemeData nuqtaTheme() {
  final scheme = ColorScheme.fromSeed(seedColor: nuqtaPrimary, primary: nuqtaPrimary);
  return ThemeData(
    colorScheme: scheme,
    useMaterial3: true,
    scaffoldBackgroundColor: const Color(0xFFF6F7FC),
    appBarTheme: const AppBarTheme(centerTitle: false, backgroundColor: Colors.white, surfaceTintColor: Colors.white, elevation: 0.5),
    inputDecorationTheme: InputDecorationTheme(border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)), filled: true, fillColor: Colors.white),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(minimumSize: const Size(48, 52), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(minimumSize: const Size(48, 52), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
    ),
    cardTheme: CardThemeData(elevation: 0, color: Colors.white, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20), side: const BorderSide(color: Color(0xFFDEE3F3)))),
  );
}
