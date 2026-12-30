import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

/// The app's colours: a flash in the evening sky: cobalt, white and electric yellow, by day and by night.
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
    bg: Color(0xFFF6F7FC),
    surface: Color(0xFFFFFFFF),
    sunken: Color(0xFFE9ECF7),
    ink: Color(0xFF11183A),
    muted: Color(0xFF5D6586),
    line: Color(0xFFDEE3F3),
    brand: Color(0xFF2340D9),
    brandDeep: Color(0xFF182FA6),
    brandSoft: Color(0xFFE5EAFF),
    gold: Color(0xFFFFC629),
    success: Color(0xFF1B7A50),
    danger: Color(0xFFC4223A),
    shadow: Color(0x1F16225A),
  );

  static const night = Palette(
    bg: Color(0xFF0A0E1F),
    surface: Color(0xFF141A33),
    sunken: Color(0xFF1F2747),
    ink: Color(0xFFEEF1FF),
    muted: Color(0xFFA3ABCE),
    line: Color(0xFF2A3358),
    brand: Color(0xFF5472FF),
    brandDeep: Color(0xFF1E32A0),
    brandSoft: Color(0xFF1E2A5E),
    gold: Color(0xFFFFCF4D),
    success: Color(0xFF55C893),
    danger: Color(0xFFF4727F),
    shadow: Color(0x66000000),
  );

  /// Gold that can be read as text.
  Color get goldInk => bg.computeLuminance() > .5 ? const Color(0xFF8A5A00) : gold;

  /// The colour at the top of pages: calmer at night than the buttons.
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

ThemeData appTheme(Brightness brightness) {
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
