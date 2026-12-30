import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

/// The app's colours: fired citadel brick, plaster and lamp light, by day and by night.
class Palette extends ThemeExtension<Palette> {
  const Palette({
    required this.bg,
    required this.surface,
    required this.sunken,
    required this.ink,
    required this.muted,
    required this.line,
    required this.brand,
    required this.brandDeep,
    required this.brandSoft,
    required this.gold,
    required this.success,
    required this.danger,
    required this.shadow,
  });

  final Color bg, surface, sunken, ink, muted, line, brand, brandDeep, brandSoft, gold, success, danger, shadow;

  static const day = Palette(
    bg: Color(0xFFFAF6F1),
    surface: Color(0xFFFFFFFF),
    sunken: Color(0xFFF3EAE0),
    ink: Color(0xFF2B1B17),
    muted: Color(0xFF7D6A60),
    line: Color(0xFFEBDFD3),
    brand: Color(0xFFB5402A),
    brandDeep: Color(0xFF86291A),
    brandSoft: Color(0xFFF8E3DC),
    gold: Color(0xFFEDA52F),
    success: Color(0xFF24784A),
    danger: Color(0xFFC0272D),
    shadow: Color(0x1F5A2A1A),
  );

  static const night = Palette(
    bg: Color(0xFF16100E),
    surface: Color(0xFF221916),
    sunken: Color(0xFF2F2420),
    ink: Color(0xFFF7EDE5),
    muted: Color(0xFFB3A096),
    line: Color(0xFF3B2E29),
    brand: Color(0xFFD9583E),
    brandDeep: Color(0xFF8E3020),
    brandSoft: Color(0xFF40231B),
    gold: Color(0xFFF3B75A),
    success: Color(0xFF5CC58A),
    danger: Color(0xFFF0716F),
    shadow: Color(0x66000000),
  );

  /// Gold that can be read as text.
  Color get goldInk => bg.computeLuminance() > .5 ? const Color(0xFF8A5A00) : gold;

  /// The citadel wall at the top of pages: calmer at night than the buttons.
  Color get wall => bg.computeLuminance() > .5 ? brand : brandDeep;

  /// Green under white text.
  Color get successFill => bg.computeLuminance() > .5 ? success : const Color(0xFF2A8453);

  @override
  Palette copyWith() => this;

  @override
  Palette lerp(Palette? other, double t) {
    if (other == null) return this;
    Color c(Color a, Color b) => Color.lerp(a, b, t)!;
    return Palette(
      bg: c(bg, other.bg),
      surface: c(surface, other.surface),
      sunken: c(sunken, other.sunken),
      ink: c(ink, other.ink),
      muted: c(muted, other.muted),
      line: c(line, other.line),
      brand: c(brand, other.brand),
      brandDeep: c(brandDeep, other.brandDeep),
      brandSoft: c(brandSoft, other.brandSoft),
      gold: c(gold, other.gold),
      success: c(success, other.success),
      danger: c(danger, other.danger),
      shadow: c(shadow, other.shadow),
    );
  }
}

extension PaletteOf on BuildContext {
  Palette get c => Theme.of(this).extension<Palette>()!;

  /// The phone asks for less movement: things appear in place.
  bool get still => MediaQuery.maybeDisableAnimationsOf(this) ?? false;
}

ThemeData qalaaTheme(Brightness brightness) {
  final p = brightness == Brightness.dark ? Palette.night : Palette.day;
  final scheme = ColorScheme.fromSeed(seedColor: p.brand, brightness: brightness).copyWith(
    primary: p.brand,
    onPrimary: Colors.white,
    surface: p.surface,
    onSurface: p.ink,
    error: p.danger,
    outline: p.line,
  );
  final base = ThemeData(colorScheme: scheme, useMaterial3: true, brightness: brightness, fontFamily: 'Plex');
  OutlineInputBorder border(Color color, [double width = 1]) =>
      OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: BorderSide(color: color, width: width));
  return base.copyWith(
    extensions: [p],
    scaffoldBackgroundColor: p.bg,
    splashFactory: InkSparkle.splashFactory,
    dividerTheme: DividerThemeData(color: p.line, thickness: 1, space: 1),
    textTheme: base.textTheme.apply(bodyColor: p.ink, displayColor: p.ink, fontFamily: 'Plex'),
    appBarTheme: AppBarTheme(
      backgroundColor: p.bg,
      surfaceTintColor: Colors.transparent,
      foregroundColor: p.ink,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: true,
      titleTextStyle: TextStyle(fontFamily: 'Plex', fontSize: 18, fontWeight: FontWeight.w700, color: p.ink),
      systemOverlayStyle: brightness == Brightness.dark ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark,
    ),
    bottomSheetTheme: BottomSheetThemeData(
      backgroundColor: p.surface,
      surfaceTintColor: Colors.transparent,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
    ),
    dialogTheme: DialogThemeData(backgroundColor: p.surface, surfaceTintColor: Colors.transparent, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24))),
    inputDecorationTheme: InputDecorationThemeData(
      filled: true,
      fillColor: p.surface,
      hintStyle: TextStyle(color: p.muted, fontWeight: FontWeight.w400),
      labelStyle: TextStyle(color: p.muted),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
      border: border(p.line),
      enabledBorder: border(p.line),
      focusedBorder: border(p.brand, 1.6),
      errorBorder: border(p.danger),
      focusedErrorBorder: border(p.danger, 1.6),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(foregroundColor: p.brand, textStyle: const TextStyle(fontFamily: 'Plex', fontWeight: FontWeight.w600, fontSize: 14)),
    ),
    switchTheme: SwitchThemeData(
      trackColor: WidgetStateProperty.resolveWith((s) => s.contains(WidgetState.selected) ? p.success : p.sunken),
      thumbColor: const WidgetStatePropertyAll(Colors.white),
      trackOutlineColor: WidgetStatePropertyAll(p.line),
    ),
    pageTransitionsTheme: const PageTransitionsTheme(builders: {
      TargetPlatform.android: PredictiveBackPageTransitionsBuilder(),
    }),
  );
}
