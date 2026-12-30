import 'dart:math' as math;

import 'package:flutter/services.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import 'format.dart';
import 'theme.dart';

/// One of the bundled two-tone icons (assets/icons): a line and a soft fill under it, in the theme's
/// colours. Big ones have a thinner line, so the weight looks the same everywhere.
class Art extends StatelessWidget {
  const Art(this.name, {super.key, this.size = 64, this.color, this.soft});

  /// On the citadel wall, a banner or a store's colour.
  const Art.light(this.name, {super.key, this.size = 64})
      : color = Colors.white,
        soft = const Color(0x47FFFFFF);

  final String name;
  final double size;
  final Color? color, soft;

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final weight = size >= 120 ? 'thin' : (size >= 60 ? 'light' : 'regular');
    return SvgPicture.asset(
      'assets/icons/$name-$weight.svg',
      width: size,
      height: size,
      excludeFromSemantics: true,
      colorMapper: _TwoTone(color ?? c.brand, soft ?? (color ?? c.gold).withValues(alpha: color == null ? .42 : .24)),
      errorBuilder: (_, _, _) => Icon(Icons.restaurant_rounded, size: size * .6, color: color ?? c.muted),
    );
  }
}

/// The files hold the line in black and the fill in magenta.
class _TwoTone extends ColorMapper {
  const _TwoTone(this.line, this.fill);
  final Color line, fill;
  @override
  Color substitute(String? id, String elementName, String attributeName, Color color) => color.r > .5 ? fill : line;
  @override
  bool operator ==(Object other) => other is _TwoTone && other.line == line && other.fill == fill;
  @override
  int get hashCode => Object.hash(line, fill);
}

/// A photo from the server, or the drawing on the store's colour while there is none.
class Photo extends StatelessWidget {
  const Photo({super.key, this.url, required this.art, this.color, this.artSize = 56, this.radius = 18});
  final String? url;
  final String art;
  final Color? color;
  final double artSize, radius;

  @override
  Widget build(BuildContext context) {
    final drawing = _ArtTile(art: art, color: color, size: artSize);
    return ClipRRect(
      borderRadius: BorderRadius.circular(radius),
      child: url == null
          ? drawing
          : url!.startsWith('data:') // a photo taken in the demo
          ? Image.memory(UriData.parse(url!).contentAsBytes(), fit: BoxFit.cover, errorBuilder: (_, _, _) => drawing)
          : Image.network(
              url!,
              fit: BoxFit.cover,
              errorBuilder: (_, _, _) => drawing,
              frameBuilder: (_, child, frame, sync) => sync
                  ? child
                  : Stack(fit: StackFit.expand, children: [
                      if (frame == null) const Shimmer(child: Bone(radius: 0)),
                      AnimatedOpacity(opacity: frame == null ? 0 : 1, duration: const Duration(milliseconds: 350), child: child),
                    ]),
            ),
    );
  }
}

class _ArtTile extends StatelessWidget {
  const _ArtTile({required this.art, this.color, required this.size});
  final String art;
  final Color? color;
  final double size;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    // A store's own colour, lifted at night so it can be seen.
    final line = color == null ? null : (Theme.of(context).brightness == Brightness.dark ? Color.lerp(color, Colors.white, .5) : color);
    return DecoratedBox(
      decoration: BoxDecoration(color: color == null ? c.brandSoft : Color.alphaBlend(color!.withValues(alpha: .16), c.sunken)),
      child: LayoutBuilder(
        builder: (_, box) => Center(child: Art(art, size: math.min(size * .82, box.biggest.shortestSide * .66), color: line)),
      ),
    );
  }
}

/// Anything tappable: it gives a little under the finger.
class Pressable extends StatefulWidget {
  const Pressable({super.key, required this.child, this.onTap, this.scale = .97, this.label, this.haptic = false});
  final Widget child;
  final VoidCallback? onTap;
  final double scale;
  final String? label;
  final bool haptic;
  @override
  State<Pressable> createState() => _PressableState();
}

class _PressableState extends State<Pressable> {
  bool _down = false;
  @override
  Widget build(BuildContext context) => Semantics(
        button: widget.onTap != null,
        label: widget.label,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTapDown: widget.onTap == null ? null : (_) => setState(() => _down = true),
          onTapUp: widget.onTap == null ? null : (_) => setState(() => _down = false),
          onTapCancel: () => setState(() => _down = false),
          onTap: widget.onTap == null
              ? null
              : () {
                  if (widget.haptic) HapticFeedback.lightImpact();
                  widget.onTap!();
                },
          child: AnimatedScale(scale: _down && !context.still ? widget.scale : 1, duration: const Duration(milliseconds: 120), curve: Curves.easeOut, child: widget.child),
        ),
      );
}

/// Rises into place the first time it is built; [index] staggers a list.
class Rise extends StatefulWidget {
  const Rise({super.key, required this.child, this.index = 0, this.from = 22});
  final Widget child;
  final int index;
  final double from;
  @override
  State<Rise> createState() => _RiseState();
}

class _RiseState extends State<Rise> with SingleTickerProviderStateMixin {
  late final _delay = math.min(widget.index, 8) * 45;
  late final _c = AnimationController(vsync: this, duration: Duration(milliseconds: 420 + _delay))..forward();
  late final _a = CurvedAnimation(parent: _c, curve: Interval(_delay / (420 + _delay), 1, curve: Curves.easeOutCubic));
  @override
  void dispose() {
    _a.dispose();
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (context.still) return widget.child;
    return AnimatedBuilder(
      animation: _a,
      child: widget.child,
      builder: (_, child) => Opacity(opacity: _a.value, child: Transform.translate(offset: Offset(0, (1 - _a.value) * widget.from), child: child)),
    );
  }
}

/// A sheen that passes over [Bone]s while content loads.
class Shimmer extends StatefulWidget {
  const Shimmer({super.key, required this.child});
  final Widget child;
  @override
  State<Shimmer> createState() => _ShimmerState();
}

class _ShimmerState extends State<Shimmer> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1300));
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    context.still ? _c.stop() : _c.repeat();
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return AnimatedBuilder(
      animation: _c,
      child: widget.child,
      builder: (_, child) => ShaderMask(
        blendMode: BlendMode.srcATop,
        shaderCallback: (r) => LinearGradient(
          begin: const Alignment(-1, -.2),
          end: const Alignment(1, .2),
          colors: [c.sunken, Color.lerp(c.sunken, c.surface, .75)!, c.sunken],
          stops: const [.3, .5, .7],
          transform: _Slide(1.5 - 3 * _c.value), // right to left, the way the page reads
        ).createShader(r),
        child: child,
      ),
    );
  }
}

class _Slide extends GradientTransform {
  const _Slide(this.dx);
  final double dx;
  @override
  Matrix4 transform(Rect bounds, {TextDirection? textDirection}) => Matrix4.translationValues(bounds.width * dx, 0, 0);
}

class Bone extends StatelessWidget {
  const Bone({super.key, this.width, this.height, this.radius = 14});
  final double? width, height;
  final double radius;
  @override
  Widget build(BuildContext context) => Container(width: width, height: height, decoration: BoxDecoration(color: context.c.sunken, borderRadius: BorderRadius.circular(radius)));
}

class Panel extends StatelessWidget {
  const Panel({super.key, required this.child, this.padding = const EdgeInsets.all(16), this.color, this.radius = 20, this.border = true});
  final Widget child;
  final EdgeInsetsGeometry padding;
  final Color? color;
  final double radius;
  final bool border;
  @override
  Widget build(BuildContext context) => Container(
        padding: padding,
        decoration: BoxDecoration(color: color ?? context.c.surface, borderRadius: BorderRadius.circular(radius), border: border ? Border.all(color: context.c.line) : null),
        child: child,
      );
}

/// The one strong button of a page. It shows its own progress, and can carry a price at its end.
class MainButton extends StatelessWidget {
  const MainButton(this.label, {super.key, this.onTap, this.busy = false, this.trailing, this.icon, this.color});
  final String label;
  final VoidCallback? onTap;
  final bool busy;
  final String? trailing;
  final IconData? icon;
  final Color? color;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final on = onTap != null || busy;
    return Pressable(
      haptic: true,
      onTap: busy ? null : onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        height: 56,
        padding: const EdgeInsets.symmetric(horizontal: 20),
        decoration: BoxDecoration(color: on ? (color ?? c.brand) : c.sunken, borderRadius: BorderRadius.circular(18)),
        child: AnimatedSwitcher(
          duration: const Duration(milliseconds: 180),
          child: busy
              ? const Center(child: SizedBox.square(dimension: 24, child: CircularProgressIndicator(strokeWidth: 2.6, color: Colors.white)))
              : DefaultTextStyle(
                  style: TextStyle(fontFamily: 'Plex', fontSize: 16, fontWeight: FontWeight.w700, color: on ? Colors.white : c.muted),
                  child: Row(
                    mainAxisAlignment: trailing == null ? MainAxisAlignment.center : MainAxisAlignment.spaceBetween,
                    children: [
                      Flexible(
                        child: Row(mainAxisSize: MainAxisSize.min, children: [
                          if (icon != null) ...[Icon(icon, size: 21, color: on ? Colors.white : c.muted), const SizedBox(width: 8)],
                          Flexible(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis)),
                        ]),
                      ),
                      if (trailing != null) Text(trailing!),
                    ],
                  ),
                ),
        ),
      ),
    );
  }
}

class QuietButton extends StatelessWidget {
  const QuietButton(this.label, {super.key, this.onTap, this.icon, this.color, this.height = 50});
  final String label;
  final VoidCallback? onTap;
  final IconData? icon;
  final Color? color;
  final double height;
  @override
  Widget build(BuildContext context) {
    final ink = color ?? context.c.ink;
    return Pressable(
      onTap: onTap,
      child: Container(
        height: height,
        padding: const EdgeInsets.symmetric(horizontal: 14),
        decoration: BoxDecoration(color: context.c.surface, borderRadius: BorderRadius.circular(16), border: Border.all(color: context.c.line)),
        child: Row(mainAxisAlignment: MainAxisAlignment.center, mainAxisSize: MainAxisSize.min, children: [
          if (icon != null) ...[Icon(icon, size: 19, color: ink), const SizedBox(width: 7)],
          Flexible(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: ink, fontWeight: FontWeight.w600))),
        ]),
      ),
    );
  }
}

class RoundButton extends StatelessWidget {
  const RoundButton(this.icon, {super.key, required this.label, this.onTap, this.color, this.background, this.size = 44, this.shadow = false});
  final IconData icon;
  final String label;
  final VoidCallback? onTap;
  final Color? color, background;
  final double size;
  final bool shadow;
  @override
  Widget build(BuildContext context) => Pressable(
        onTap: onTap,
        label: label,
        scale: .88,
        child: Container(
          width: size,
          height: size,
          decoration: BoxDecoration(
            color: background ?? context.c.surface,
            shape: BoxShape.circle,
            boxShadow: shadow ? [BoxShadow(color: context.c.shadow, blurRadius: 14, offset: const Offset(0, 4))] : null,
          ),
          child: Icon(icon, size: size * .5, color: color ?? context.c.ink),
        ),
      );
}

/// A plain "+" that opens into "− 2 +" once there is something to count.
class QuantityStepper extends StatelessWidget {
  const QuantityStepper({super.key, required this.value, required this.onChanged, this.min = 0, this.max = 50, this.size = 38, this.binAtOne = false});
  final int value, min, max;
  final ValueChanged<int> onChanged;
  final double size;
  final bool binAtOne;

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final open = value > 0;
    return AnimatedContainer(
      duration: const Duration(milliseconds: 240),
      curve: Curves.easeOutBack,
      height: size,
      width: open ? size * 2.9 : size,
      decoration: BoxDecoration(color: open ? c.surface : c.brand, borderRadius: BorderRadius.circular(size), border: Border.all(color: open ? c.line : c.brand), boxShadow: [BoxShadow(color: c.shadow, blurRadius: 8, offset: const Offset(0, 2))]),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(size),
        child: OverflowBox(
          maxWidth: open ? size * 2.9 : size,
          alignment: AlignmentDirectional.centerEnd,
          child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            if (open)
              _side(context, binAtOne && value == 1 ? Icons.delete_outline_rounded : Icons.remove_rounded, 'أنقص', value <= min ? null : () => onChanged(value - 1), c.ink),
            if (open) Rolling('$value', style: TextStyle(fontWeight: FontWeight.w700, fontSize: size * .42, color: c.ink)),
            _side(context, Icons.add_rounded, 'زيد', value >= max ? null : () => onChanged(value + 1), open ? c.brand : Colors.white),
          ]),
        ),
      ),
    );
  }

  Widget _side(BuildContext context, IconData icon, String label, VoidCallback? tap, Color color) => Pressable(
        scale: .8,
        haptic: true,
        label: label,
        onTap: tap,
        child: SizedBox.square(dimension: size - 2, child: Icon(icon, size: size * .55, color: tap == null ? context.c.line : color)),
      );
}

/// Text that rolls to its new value (counts, totals).
class Rolling extends StatelessWidget {
  const Rolling(this.text, {super.key, this.style});
  final String text;
  final TextStyle? style;
  @override
  Widget build(BuildContext context) => AnimatedSwitcher(
        duration: Duration(milliseconds: context.still ? 0 : 260),
        switchInCurve: Curves.easeOutCubic,
        switchOutCurve: Curves.easeInCubic,
        transitionBuilder: (child, a) => ClipRect(child: SlideTransition(position: Tween(begin: Offset(0, child.key == ValueKey(text) ? .7 : -.7), end: Offset.zero).animate(a), child: FadeTransition(opacity: a, child: child))),
        child: Text(text, key: ValueKey(text), style: style),
      );
}

class Money extends StatelessWidget {
  const Money(this.amount, {super.key, this.size = 15, this.color, this.weight = FontWeight.w700, this.free = false});
  final int amount;
  final double size;
  final Color? color;
  final FontWeight weight;

  /// Zero reads "مجاني".
  final bool free;
  @override
  Widget build(BuildContext context) => Rolling(free && amount == 0 ? 'مجاني' : money(amount), style: TextStyle(fontFamily: 'Plex', fontSize: size, fontWeight: weight, color: color ?? (free && amount == 0 ? context.c.success : context.c.ink)));
}

class Tag extends StatelessWidget {
  const Tag(this.text, {super.key, this.icon, this.color, this.solid = false});
  final String text;
  final IconData? icon;
  final Color? color;
  final bool solid;
  @override
  Widget build(BuildContext context) {
    final ink = color ?? context.c.muted;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(color: solid ? ink : ink == context.c.goldInk ? context.c.gold.withValues(alpha: .22) : ink.withValues(alpha: .12), borderRadius: BorderRadius.circular(10)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        if (icon != null) ...[Icon(icon, size: 14, color: solid ? Colors.white : ink), const SizedBox(width: 4)],
        Flexible(child: Text(text, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12, height: 1.4, fontWeight: FontWeight.w600, color: solid ? Colors.white : ink))),
      ]),
    );
  }
}

class Heading extends StatelessWidget {
  const Heading(this.text, {super.key, this.action, this.onAction, this.padding = const EdgeInsets.fromLTRB(20, 26, 20, 12)});
  final String text;
  final String? action;
  final VoidCallback? onAction;
  final EdgeInsets padding;
  @override
  Widget build(BuildContext context) => Padding(
        padding: padding,
        child: Row(children: [
          Expanded(child: Text(text, style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w700))),
          if (action != null) Pressable(onTap: onAction, child: Padding(padding: const EdgeInsets.symmetric(vertical: 6), child: Text(action!, style: TextStyle(color: context.c.brand, fontWeight: FontWeight.w600)))),
        ]),
      );
}

/// Nothing here, and what to do about it.
class Blank extends StatelessWidget {
  const Blank({super.key, required this.art, required this.title, this.text, this.action, this.onAction});
  final String art, title;
  final String? text, action;
  final VoidCallback? onAction;
  @override
  Widget build(BuildContext context) => Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(32),
          child: Rise(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              Floating(
                child: Container(width: 148, height: 148, alignment: Alignment.center, decoration: BoxDecoration(color: context.c.brandSoft, shape: BoxShape.circle), child: Art(art, size: 88)),
              ),
              const SizedBox(height: 18),
              Text(title, textAlign: TextAlign.center, style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w700)),
              if (text != null) ...[const SizedBox(height: 6), Text(text!, textAlign: TextAlign.center, style: TextStyle(color: context.c.muted, height: 1.6))],
              if (action != null) ...[const SizedBox(height: 20), SizedBox(width: 220, child: MainButton(action!, onTap: onAction))],
            ]),
          ),
        ),
      );
}

/// Bobs gently, as if it floats.
class Floating extends StatefulWidget {
  const Floating({super.key, required this.child, this.by = 6});
  final Widget child;
  final double by;
  @override
  State<Floating> createState() => _FloatingState();
}

class _FloatingState extends State<Floating> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1900));
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    context.still ? _c.stop() : _c.repeat(reverse: true);
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
        animation: _c,
        child: widget.child,
        builder: (_, child) => Transform.translate(offset: Offset(0, -widget.by * Curves.easeInOut.transform(_c.value)), child: child),
      );
}

/// A short note that drops from the top and leaves by itself.
void toast(BuildContext context, String text, {bool bad = false, IconData? icon}) {
  final overlay = Overlay.of(context, rootOverlay: true);
  final c = context.c;
  late OverlayEntry entry;
  entry = OverlayEntry(
    builder: (_) => _Toast(text: text, color: bad ? c.danger : c.ink, ink: bad ? Colors.white : c.bg, icon: icon ?? (bad ? Icons.error_outline_rounded : Icons.check_circle_outline_rounded), onDone: () => entry.remove()),
  );
  if (bad) HapticFeedback.mediumImpact();
  overlay.insert(entry);
}

class _Toast extends StatefulWidget {
  const _Toast({required this.text, required this.color, required this.ink, required this.icon, required this.onDone});
  final String text;
  final Color color, ink;
  final IconData icon;
  final VoidCallback onDone;
  @override
  State<_Toast> createState() => _ToastState();
}

class _ToastState extends State<_Toast> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 3200))..forward().whenComplete(widget.onDone);
  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Positioned(
        top: MediaQuery.paddingOf(context).top + 10,
        left: 16,
        right: 16,
        child: IgnorePointer(
          child: AnimatedBuilder(
            animation: _c,
            builder: (_, child) {
              final v = _c.value < .12 ? Curves.easeOutBack.transform(_c.value / .12) : _c.value > .92 ? 1 - Curves.easeIn.transform((_c.value - .92) / .08) : 1.0;
              return Transform.translate(offset: Offset(0, (v - 1) * 90), child: Opacity(opacity: v.clamp(0, 1), child: child));
            },
            child: Semantics(
              liveRegion: true,
              child: Material(
                color: widget.color,
                borderRadius: BorderRadius.circular(18),
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
                  child: Row(children: [
                    Icon(widget.icon, color: widget.ink, size: 21),
                    const SizedBox(width: 10),
                    Expanded(child: Text(widget.text, style: TextStyle(fontFamily: 'Plex', color: widget.ink, fontWeight: FontWeight.w600, height: 1.4))),
                  ]),
                ),
              ),
            ),
          ),
        ),
      );
}

/// Paper and lamp-light coloured confetti, once.
class Confetti extends StatefulWidget {
  const Confetti({super.key});
  @override
  State<Confetti> createState() => _ConfettiState();
}

class _ConfettiState extends State<Confetti> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 2600))..forward();
  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => context.still
      ? const SizedBox.shrink()
      : IgnorePointer(child: CustomPaint(size: Size.infinite, painter: _ConfettiPainter(_c, [context.c.brand, context.c.gold, context.c.success, const Color(0xFF3C7DA8)])));
}

class _ConfettiPainter extends CustomPainter {
  _ConfettiPainter(this.t, this.colors) : super(repaint: t);
  final Animation<double> t;
  final List<Color> colors;
  static final _bits = [
    for (final r in [math.Random(7)])
      for (var i = 0; i < 70; i++) (x: r.nextDouble() * 2 - 1, up: .55 + r.nextDouble() * .6, spin: r.nextDouble() * 14, size: 5 + r.nextDouble() * 6, color: r.nextInt(4), sway: r.nextDouble() * 6),
  ];
  @override
  void paint(Canvas canvas, Size size) {
    final v = t.value;
    final paint = Paint();
    for (final b in _bits) {
      final x = size.width / 2 + b.x * size.width * .62 * Curves.easeOut.transform(v) + math.sin(v * 9 + b.sway) * 8;
      final y = size.height * .42 - b.up * size.height * .85 * v + size.height * 1.5 * v * v;
      paint.color = colors[b.color].withValues(alpha: (1 - math.max(0.0, v - .75) * 4).clamp(0.0, 1.0));
      canvas
        ..save()
        ..translate(x, y)
        ..rotate(b.spin * v)
        ..drawRRect(RRect.fromRectAndRadius(Rect.fromCenter(center: Offset.zero, width: b.size, height: b.size * (.35 + .5 * math.cos(b.spin * v * 2).abs())), const Radius.circular(1.5)), paint)
        ..restore();
    }
  }

  @override
  bool shouldRepaint(_ConfettiPainter old) => false;
}

/// Slide to do something that should not happen by a stray tap ("delivered").
class SlideToConfirm extends StatefulWidget {
  const SlideToConfirm(this.label, {super.key, required this.onDone, this.color, this.busy = false});
  final String label;
  final Future<void> Function() onDone;
  final Color? color;
  final bool busy;
  @override
  State<SlideToConfirm> createState() => _SlideToConfirmState();
}

class _SlideToConfirmState extends State<SlideToConfirm> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 260));
  bool _busy = false;
  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  Future<void> _done() async {
    if (_busy) return;
    HapticFeedback.heavyImpact();
    setState(() => _busy = true);
    await _c.forward();
    try {
      await widget.onDone();
    } finally {
      if (mounted) {
        setState(() => _busy = false);
        _c.reverse();
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final color = widget.color ?? context.c.successFill;
    final rtl = Directionality.of(context) == TextDirection.rtl;
    return Semantics(
      button: true,
      label: widget.label,
      onTap: _done,
      child: LayoutBuilder(builder: (_, box) {
        final way = box.maxWidth - 56;
        return GestureDetector(
          onHorizontalDragUpdate: _busy ? null : (d) => _c.value += (rtl ? -d.delta.dx : d.delta.dx) / way,
          onHorizontalDragEnd: _busy ? null : (_) => _c.value > .8 ? _done() : _c.reverse(),
          child: AnimatedBuilder(
            animation: _c,
            builder: (_, _) => Container(
              height: 58,
              decoration: BoxDecoration(color: Color.lerp(color.withValues(alpha: .16), color, _c.value), borderRadius: BorderRadius.circular(20)),
              child: Stack(children: [
                Center(child: ExcludeSemantics(child: Opacity(opacity: (1 - _c.value * 1.6).clamp(0, 1), child: Text(widget.label, style: TextStyle(color: context.c.success, fontWeight: FontWeight.w700, fontSize: 16))))),
                PositionedDirectional(
                  start: 4 + way * _c.value,
                  top: 4,
                  child: Container(
                    width: 50,
                    height: 50,
                    decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(17)),
                    child: _busy ? const Padding(padding: EdgeInsets.all(14), child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white)) : Icon(rtl ? Icons.keyboard_double_arrow_left_rounded : Icons.keyboard_double_arrow_right_rounded, color: Colors.white),
                  ),
                ),
              ]),
            ),
          ),
        );
      }),
    );
  }
}

/// A ring that keeps spreading: "this is happening now".
class Pulse extends StatefulWidget {
  const Pulse({super.key, required this.child, this.color, this.on = true, this.size = 40});
  final Widget child;
  final Color? color;
  final bool on;
  final double size;
  @override
  State<Pulse> createState() => _PulseState();
}

class _PulseState extends State<Pulse> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1600));
  void _run() => widget.on && !context.still ? _c.repeat() : _c.reset();
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _run();
  }

  @override
  void didUpdateWidget(Pulse old) {
    super.didUpdateWidget(old);
    if (old.on != widget.on) _run();
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
        animation: _c,
        child: widget.child,
        builder: (_, child) => CustomPaint(painter: _Ring(_c.value, widget.on ? (widget.color ?? context.c.brand) : Colors.transparent, widget.size / 2), child: child),
      );
}

class _Ring extends CustomPainter {
  _Ring(this.v, this.color, this.radius);
  final double v, radius;
  final Color color;
  @override
  void paint(Canvas canvas, Size size) {
    if (v == 0 || color.a == 0) return;
    canvas.drawCircle(size.center(Offset.zero), radius * (1 + v * .55), Paint()..color = color.withValues(alpha: .28 * (1 - v)));
  }

  @override
  bool shouldRepaint(_Ring old) => old.v != v || old.color != color;
}

/// A sheet that hugs its content, with a handle.
Future<T?> sheet<T>(BuildContext context, Widget Function(BuildContext) builder, {bool tall = false}) => showModalBottomSheet<T>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
        child: ConstrainedBox(
          constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * (tall ? .94 : .86)),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Container(width: 44, height: 5, margin: const EdgeInsets.only(top: 10, bottom: 6), decoration: BoxDecoration(color: context.c.line, borderRadius: BorderRadius.circular(5))),
            Flexible(child: builder(context)),
          ]),
        ),
      ),
    );

Future<bool> confirm(BuildContext context, String title, {String? text, String yes = 'نعم', String no = 'لا', bool bad = false}) async =>
    await sheet<bool>(
      context,
      (context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 14, 20, 24),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text(title, textAlign: TextAlign.center, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
          if (text != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text(text, textAlign: TextAlign.center, style: TextStyle(color: context.c.muted, height: 1.6))),
          const SizedBox(height: 22),
          Row(children: [
            Expanded(child: QuietButton(no, height: 56, onTap: () => Navigator.pop(context, false))),
            const SizedBox(width: 12),
            Expanded(child: MainButton(yes, color: bad ? context.c.danger : null, onTap: () => Navigator.pop(context, true))),
          ]),
        ]),
      ),
    ) ??
    false;

Future<void> dial(BuildContext context, String phone) async {
  final ok = await launchUrl(Uri(scheme: 'tel', path: phone.replaceAll(' ', ''))).catchError((_) => false);
  if (!ok && context.mounted) toast(context, 'ما كدرنا نفتح الاتصال. الرقم: $phone', bad: true);
}
