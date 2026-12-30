import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import 'brand.dart';
import 'theme.dart';

/// The courier's colours. [edge] cuts the drawing out of whatever it passes over.
typedef CourierLook = ({Color bike, Color cloth, Color box, Color bolt, Color dark, Color edge});

const _onBrand = (bike: Color(0xFFFFC629), cloth: Color(0xFFFFFFFF), box: Color(0xFFFFFFFF), bolt: Color(0xFF2340D9), dark: Color(0xFF11183A));

/// A courier on a scooter, riding to the left. The ground is y = 0, the middle x = 0, about 100 wide and 92 high.
/// [spin] turns the wheels (radians), [lift] raises the front wheel (radians), [lean] bends the rider forward (0 to 1).
void paintCourier(Canvas canvas, CourierLook look, {double spin = 0, double lift = 0, double lean = 0, double light = 1}) {
  canvas.save();
  if (lift != 0) {
    canvas
      ..translate(28, -2)
      ..rotate(lift)
      ..translate(-28, 2);
  }
  final hip = const Offset(14, -41), shoulder = Offset(5 - 7 * lean, -65 + 3 * lean), head = shoulder + Offset(-3 - 3 * lean, -13 + lean);

  Path line(List<Offset> p) => Path()..addPolygon(p, false);
  final rear = Path()
    ..moveTo(-2, -19)
    ..lineTo(8, -34)
    ..quadraticBezierTo(10, -37, 15, -37)
    ..lineTo(41, -37)
    ..quadraticBezierTo(48, -35, 48, -25)
    ..lineTo(47, -20)
    ..quadraticBezierTo(40, -27, 29, -27)
    ..quadraticBezierTo(15, -26, 13, -11)
    ..lineTo(-17, -11)
    ..quadraticBezierTo(-20, -15, -17, -19)
    ..close();
  final shield = Path()
    ..moveTo(-25, -51)
    ..quadraticBezierTo(-19, -53, -17, -47)
    ..lineTo(-10, -12)
    ..lineTo(-19, -11)
    ..quadraticBezierTo(-23, -28, -30, -34)
    ..quadraticBezierTo(-31, -45, -25, -51)
    ..close();
  final fender = Path()
    ..moveTo(-44, -14)
    ..quadraticBezierTo(-42, -27, -29, -27)
    ..lineTo(-24, -24)
    ..quadraticBezierTo(-36, -22, -38, -13)
    ..close();
  final box = Path()..addRRect(RRect.fromRectAndRadius(const Rect.fromLTWH(24, -69, 29, 29), const Radius.circular(5)));
  final seat = Path()..addRRect(RRect.fromRectAndRadius(const Rect.fromLTWH(5, -41, 24, 6), const Radius.circular(3)));
  final torso = line([hip, shoulder]);
  final arm = Path()
    ..moveTo(shoulder.dx - 1, shoulder.dy + 4)
    ..quadraticBezierTo(-4, -49, -20, -51);
  final leg = line([hip + const Offset(-1, 1), const Offset(-7, -36), const Offset(-6, -16), const Offset(-12, -15)]);
  final fork = line(const [Offset(-23, -48), Offset(-30, -11)]);
  final helmet = Path()..addOval(Rect.fromCircle(center: head, radius: 9.5));
  final visor = Path()
    ..moveTo(head.dx - 10.5, head.dy - 3)
    ..lineTo(head.dx - 1, head.dy - 3)
    ..lineTo(head.dx - 2, head.dy + 4)
    ..lineTo(head.dx - 10, head.dy + 4)
    ..close();
  const wheels = [Offset(-30, -11), Offset(30, -11)];

  Paint stroke(Color c, double w) => Paint()
    ..color = c
    ..style = PaintingStyle.stroke
    ..strokeWidth = w
    ..strokeCap = StrokeCap.round
    ..strokeJoin = StrokeJoin.round;
  Paint fill(Color c) => Paint()..color = c;

  // The headlight, ahead of everything.
  if (light > 0) {
    const beam = Rect.fromLTRB(-92, -52, -30, -4);
    canvas.drawPath(
      Path()..addPolygon(const [Offset(-30, -44), Offset(-92, -52), Offset(-92, -4), Offset(-30, -37)], true),
      Paint()..shader = LinearGradient(begin: Alignment.centerRight, end: Alignment.centerLeft, colors: [look.bike.withValues(alpha: .5 * light), look.bike.withValues(alpha: 0)]).createShader(beam),
    );
  }
  // The cut-out.
  const cut = 6.0;
  for (final p in [rear, shield, fender, box, seat, helmet]) {
    canvas.drawPath(p, stroke(look.edge, cut));
  }
  canvas
    ..drawPath(torso, stroke(look.edge, 14 + cut))
    ..drawPath(arm, stroke(look.edge, 6.5 + cut))
    ..drawPath(leg, stroke(look.edge, 8 + cut))
    ..drawPath(fork, stroke(look.edge, 4 + cut));
  for (final w in wheels) {
    canvas.drawCircle(w, 11 + cut / 2, fill(look.edge));
  }

  canvas.drawPath(fork, stroke(look.dark, 4));
  for (final w in wheels) {
    canvas
      ..drawCircle(w, 11, fill(look.dark))
      ..drawCircle(w, 6, fill(look.box))
      ..save()
      ..translate(w.dx, w.dy)
      ..rotate(-spin);
    for (var i = 0; i < 3; i++) {
      canvas
        ..rotate(math.pi / 3)
        ..drawLine(const Offset(-6, 0), const Offset(6, 0), stroke(look.dark, 1.5));
    }
    canvas.restore();
  }
  canvas
    ..drawPath(box, fill(look.box))
    ..drawPath(Path()..addPolygon([for (final p in flash) p * .82 + const Offset(38.5, -54.5)], true), fill(look.bolt))
    ..drawPath(rear, fill(look.bike))
    ..drawPath(fender, fill(look.bike))
    ..drawPath(seat, fill(look.dark))
    ..drawPath(leg, stroke(look.dark, 8))
    ..drawPath(shield, fill(look.bike))
    ..drawCircle(const Offset(-28.5, -41), 3.6, fill(const Color(0xFFFFF6D6)))
    ..drawCircle(const Offset(47, -30), 2.4, fill(const Color(0xFFFF5A4F)))
    ..drawPath(torso, stroke(look.cloth, 14))
    ..drawPath(line(const [Offset(-24, -53), Offset(-17, -52)]), stroke(look.dark, 3.6))
    ..drawPath(arm, stroke(Color.lerp(look.cloth, look.dark, .16)!, 6.5))
    ..drawPath(helmet, fill(look.bike))
    ..drawPath(visor, fill(look.dark))
    ..restore();
}

/// The mark with the courier riding round it: before it on the way left, behind it on the way right.
/// The frame is 200 by 170; the letter stands in the middle.
class RidePainter extends CustomPainter {
  const RidePainter({required this.angle, required this.look, required this.letter, required this.bolt, this.drawn = 1, this.trail = 2.4, this.pulse = 0});

  /// Where the courier is: 0 right, a quarter turn is the nearest point, half a turn left.
  final double angle;
  final CourierLook look;
  final Color letter, bolt;
  final double drawn, trail, pulse;

  static const frame = Size(200, 170), centre = Offset(100, 108), wide = 74.0, deep = 24.0, tilt = -.1;

  static Offset at(double a) {
    final x = wide * math.cos(a), y = deep * math.sin(a);
    return centre + Offset(x * math.cos(tilt) - y * math.sin(tilt), x * math.sin(tilt) + y * math.cos(tilt));
  }

  /// The light he leaves on the road: solid in the middle, soft at the edges, thinner far away and further back.
  static void road(Canvas canvas, Color color, double angle, double length, {required bool front}) {
    if (length <= .01) return;
    const steps = 40, across = [-1.0, -.45, .45, 1.0];
    final places = <Offset>[], colors = <Color>[], corners = <int>[];
    for (var i = 0; i <= steps; i++) {
      final k = i / steps, a = angle - length * (1 - k), near = .5 + .5 * math.sin(a), p = at(a);
      final next = at(a + .01) - p, side = Offset(-next.dy, next.dx) / next.distance;
      final half = (1.2 + 2.6 * k) * (.55 + .45 * near);
      for (final x in across) {
        places.add(p + side * half * x);
        colors.add(color.withValues(alpha: x.abs() == 1 ? 0 : math.sqrt(k) * (.45 + .55 * near)));
      }
      if (i == steps || (math.sin(a + length / steps / 2) >= 0) != front) continue;
      for (var j = 0; j < 3; j++) {
        final n = i * 4 + j;
        corners.addAll([n, n + 1, n + 4, n + 1, n + 4, n + 5]);
      }
    }
    canvas.drawVertices(ui.Vertices(ui.VertexMode.triangles, places, colors: colors, indices: corners), BlendMode.dst, Paint());
  }

  static void courier(Canvas canvas, CourierLook look, double angle, {double lean = .2}) {
    final s = math.sin(angle), p = at(angle);
    // Turning, it is seen from its end for a moment; behind the letter it is further away.
    final turn = s.abs() < .001 ? .2 : 1.2 * s / (s.abs() + .2);
    final size = .46 + .11 * s;
    canvas
      ..save()
      ..translate(p.dx, p.dy + 1)
      ..rotate(tilt * .6)
      ..scale(size * (turn.abs() < .3 ? .3 * (s < 0 ? -1 : 1) : turn), size);
    paintCourier(canvas, look, spin: angle * 9, lean: lean);
    canvas.restore();
  }

  @override
  void paint(Canvas canvas, Size size) {
    canvas
      ..save()
      ..scale(size.width / frame.width);
    final ahead = math.sin(angle) >= 0;
    road(canvas, bolt, angle, trail, front: false);
    if (!ahead) courier(canvas, look, angle);
    canvas
      ..save()
      ..translate(46, 26);
    MarkPainter(t: drawn, color: letter, bolt: Color.lerp(bolt, Colors.white, pulse * .5)!).paint(canvas, const Size(100, 100));
    canvas.restore();
    road(canvas, bolt, angle, trail, front: true);
    if (ahead) courier(canvas, look, angle);
    canvas.restore();
  }

  @override
  bool shouldRepaint(RidePainter old) => old.angle != angle || old.drawn != drawn || old.letter != letter || old.look != look;
}

/// Waiting: the courier keeps riding round the letter. It shows itself only if the wait is felt.
class RideLoader extends StatefulWidget {
  const RideLoader({super.key, this.width = 190, this.text, this.onBrand = false, this.patience = const Duration(milliseconds: 260)});
  final double width;
  final String? text;
  final bool onBrand;
  final Duration patience;
  @override
  State<RideLoader> createState() => _RideLoaderState();
}

class _RideLoaderState extends State<RideLoader> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1500));

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    context.still ? (_c..stop()..value = .25) : _c.repeat();
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final night = c.bg.computeLuminance() < .5;
    final look = widget.onBrand || night
        ? (bike: _onBrand.bike, cloth: _onBrand.cloth, box: _onBrand.box, bolt: _onBrand.bolt, dark: widget.onBrand ? _onBrand.dark : const Color(0xFF3A4680), edge: widget.onBrand ? c.wall : c.bg)
        : (bike: c.gold, cloth: c.brand, box: c.brandDeep, bolt: c.gold, dark: c.ink, edge: c.bg);
    return Semantics(
      label: widget.text ?? 'لحظة',
      liveRegion: true,
      child: TweenAnimationBuilder<double>(
        tween: Tween(begin: 0, end: 1),
        duration: widget.patience + const Duration(milliseconds: 240),
        curve: Interval(widget.patience.inMilliseconds / (widget.patience.inMilliseconds + 240), 1),
        builder: (_, v, child) => Opacity(opacity: v, child: child),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          RepaintBoundary(
            child: AnimatedBuilder(
              animation: _c,
              builder: (_, _) => CustomPaint(size: Size(widget.width, widget.width * .85), painter: RidePainter(angle: _c.value * 2 * math.pi, look: look, letter: widget.onBrand || night ? Colors.white : c.brand, bolt: c.gold)),
            ),
          ),
          if (widget.text case final text?) ExcludeSemantics(child: Text(text, textAlign: TextAlign.center, style: TextStyle(color: widget.onBrand ? Colors.white : c.muted, fontWeight: FontWeight.w600))),
        ]),
      ),
    );
  }
}

/// Covers a page while its order is being sent, so nothing under it is pressed twice.
class RideCover extends StatelessWidget {
  const RideCover({super.key, required this.on, required this.text, required this.child});
  final bool on;
  final String text;
  final Widget child;
  @override
  Widget build(BuildContext context) => Stack(children: [
        child,
        if (on)
          Positioned.fill(
            child: TweenAnimationBuilder<double>(
              tween: Tween(begin: 0, end: 1),
              duration: const Duration(milliseconds: 480),
              curve: const Interval(.5, 1), // a quick answer never shows it
              builder: (_, v, cover) => Opacity(opacity: v, child: cover),
              child: AbsorbPointer(child: Material(color: context.c.wall, child: Center(child: RideLoader(onBrand: true, width: 240, text: text, patience: Duration.zero)))),
            ),
          ),
      ]);
}

/// The opening. The courier comes in from the right, rides once round the letter while his light draws it, the flash lands,
/// and he takes off to the left, writing the rest of the name behind him. A tap goes straight to the app.
class Opening extends StatefulWidget {
  const Opening({super.key, required this.onDone, this.subtitle = 'اللي تشتهيه يوصل لباب بيتك'});
  final VoidCallback onDone;
  final String subtitle;
  @override
  State<Opening> createState() => _OpeningState();
}

class _OpeningState extends State<Opening> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: OpeningPainter.length));
  bool _started = false, _left = false, _off = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    if (context.still) {
      _c.value = 1;
      Future.delayed(const Duration(milliseconds: 700), _done);
      return;
    }
    _c
      ..addListener(() {
        if (!_off && _c.value * OpeningPainter.length > OpeningPainter.launch) {
          _off = true;
          HapticFeedback.lightImpact();
        }
      })
      ..forward().whenComplete(_done);
  }

  void _done() {
    if (_left || !mounted) return;
    _left = true;
    widget.onDone();
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Palette.day.brand,
        body: Semantics(
          label: 'وميض، ${widget.subtitle}',
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: _done,
            child: AnimatedBuilder(animation: _c, builder: (_, _) => CustomPaint(size: Size.infinite, painter: OpeningPainter(_c.value * OpeningPainter.length, widget.subtitle))),
          ),
        ),
      );
}

class OpeningPainter extends CustomPainter {
  const OpeningPainter(this.ms, this.subtitle);
  final double ms;
  final String subtitle;

  /// Milliseconds: he reaches the letter, leaves it, and the whole.
  static const arrive = 420.0, launch = 1820.0, length = 3000;
  static const _look = (bike: Color(0xFFFFC629), cloth: Color(0xFFFFFFFF), box: Color(0xFFFFFFFF), bolt: Color(0xFF2340D9), dark: Color(0xFF11183A), edge: Color(0xFF2340D9));
  static const _white = Colors.white, _gold = Color(0xFFFFC629);

  double _part(double from, double to, [Curve curve = Curves.linear]) => curve.transform(((ms - from) / (to - from)).clamp(0.0, 1.0));

  TextPainter _text(String s, double size, FontWeight weight, Color color, double max) =>
      TextPainter(text: TextSpan(text: s, style: TextStyle(fontFamily: 'Plex', fontSize: size, fontWeight: weight, color: color, height: 1.4)), textDirection: TextDirection.rtl, textAlign: TextAlign.center)..layout(maxWidth: max);

  @override
  void paint(Canvas canvas, Size size) {
    // Everything is laid out in the ride's own units, about 1.35 of them to a phone's pixel.
    final k = math.min(size.width / 260, size.height / 420).clamp(.6, 2.2);
    final w = size.width / k, h = size.height / k;
    canvas
      ..save()
      ..scale(k);
    final middle = Offset(w / 2, h / 2 - 12);
    final from = middle - RidePainter.centre; // of the ride's frame
    const quarter = math.pi / 2, turn = 2 * math.pi;
    final near = RidePainter.at(quarter) + from; // where he joins and leaves the round

    // A soft light behind it all, as if the letter lit the place.
    final glow = _part(300, 1500, Curves.easeOut);
    canvas.drawCircle(middle - const Offset(0, 24), 150, Paint()..shader = RadialGradient(colors: [const Color(0xFF6C86FF).withValues(alpha: .42 * glow), const Color(0x006C86FF)]).createShader(Rect.fromCircle(center: middle - const Offset(0, 24), radius: 150)));

    final going = _part(launch - 40, launch + 460, Curves.easeInOutCubic);
    // The letter goes from the middle to its place at the head of the name.
    final word = _text('ميض', 62, FontWeight.w700, _white, w);
    final line = word.computeDistanceToActualBaseline(TextBaseline.alphabetic);
    const small = .78, gap = 5.0;
    final whole = word.width + gap + 70 * small; // the letter spans 14 to 84 of its hundred
    final right = w / 2 + whole / 2, base = near.dy - 2;
    final startAt = from + const Offset(46, 26), endAt = Offset(right - 84 * small, base - 66 * small);
    final markAt = Offset.lerp(startAt, endAt, going)!, markSize = 1 + (small - 1) * going;

    final round = _part(arrive, launch);
    final angle = quarter + turn * round;
    final riding = ms >= arrive && ms < launch;
    final behind = riding && math.sin(angle) < 0;
    // The road fades in as he joins and burns out once he has gone.
    final road = math.min(2.6, turn * round), roadAlpha = 1 - _part(launch, launch + 260);

    void ride(void Function() draw) {
      canvas
        ..save()
        ..translate(from.dx, from.dy);
      draw();
      canvas.restore();
    }

    if (ms >= arrive && roadAlpha > 0) ride(() => RidePainter.road(canvas, _gold.withValues(alpha: 1), angle, road * roadAlpha, front: false));
    if (behind) ride(() => RidePainter.courier(canvas, _look, angle));

    // The letter: drawn during the round, the flash lands as it closes.
    final drawn = .72 * _part(arrive + 60, launch - 260) + .28 * _part(launch - 200, launch + 120);
    if (drawn > 0) {
      canvas
        ..save()
        ..translate(markAt.dx, markAt.dy);
      MarkPainter(t: drawn, color: _white, bolt: _gold).paint(canvas, Size.square(100 * markSize));
      canvas.restore();
    }

    // Taking off: slower, then all at once.
    final since = math.max(0.0, ms - launch) / 1000;
    final speed = RidePainter.wide * turn / ((launch - arrive) / 1000);
    final x = ms < arrive
        ? () {
            final left = (arrive - ms) / 1000; // coming in, slowing to the speed of the round
            return near.dx + speed * left + 420 * left * left;
          }()
        : near.dx - speed * since * .55 - 1500 * since * since;

    // The rest of the name appears where he has passed.
    if (ms > launch) {
      final markLeft = markAt.dx + 10 * markSize, reveal = x + 16;
      if (reveal < markLeft) {
        canvas
          ..save()
          ..clipRect(Rect.fromLTRB(reveal, 0, markLeft + 40 * going, h));
        word.paint(canvas, Offset(right - 70 * small - gap - word.width, base - line));
        // Fresh behind him, the letters are still lit.
        final lit = 1 - _part(launch + 200, launch + 700);
        if (lit > 0) {
          canvas
            ..saveLayer(null, Paint()..color = Colors.white.withValues(alpha: lit))
            ..translate(0, 0);
          _text('ميض', 62, FontWeight.w700, _gold, w).paint(canvas, Offset(right - 70 * small - gap - word.width, base - line));
          canvas.restore();
        }
        canvas.restore();
      }
      // Streaks and dust.
      final go = _part(launch, launch + 360);
      for (final (i, (up, long)) in const [(8.0, 60.0), (20.0, 90.0), (33.0, 48.0), (44.0, 72.0)].indexed) {
        final a = math.sin(math.pi * _part(launch + 40.0 * i, launch + 420 + 40.0 * i));
        if (a > 0) canvas.drawLine(Offset(x + 34, near.dy - up), Offset(x + 34 + long * a, near.dy - up), Paint()..color = (i.isEven ? _gold : _white).withValues(alpha: .75 * a)..strokeWidth = 2.2..strokeCap = StrokeCap.round);
      }
      if (go < 1) {
        for (final (i, dx) in const [6.0, 20.0, 31.0, -4.0].indexed) {
          canvas.drawCircle(Offset(near.dx + 18 + dx * (1 + go), near.dy - 3 - (5 + 3 * i) * go), (1.6 + i * .7) * (1 + 1.6 * go), Paint()..color = _white.withValues(alpha: .32 * (1 - go)));
        }
      }
    }

    if (ms >= arrive && roadAlpha > 0) ride(() => RidePainter.road(canvas, _gold, angle, road * roadAlpha, front: true));
    if (riding && !behind) ride(() => RidePainter.courier(canvas, _look, angle));
    if (!riding && x > -80) {
      final rise = math.sin(math.pi * _part(launch, launch + 420, Curves.easeOut)) * .3;
      final tilt = RidePainter.tilt * .6 * (ms < arrive ? _part(120, arrive) : 1 - _part(launch, launch + 160));
      canvas
        ..save()
        ..translate(x, near.dy + 1)
        ..rotate(tilt)
        ..scale(.57);
      paintCourier(canvas, _look, spin: -x * .16, lift: rise, lean: ms < arrive ? .5 : .2 + .8 * _part(launch, launch + 200), light: 1);
      canvas.restore();
    }

    final words = _part(launch + 420, launch + 760, Curves.easeOutCubic);
    if (words > 0) {
      final t = _text(subtitle, 14.5, FontWeight.w500, const Color(0xFFD5DDFF).withValues(alpha: words), w - 40);
      t.paint(canvas, Offset(w / 2 - t.width / 2, base + 34 + 10 * (1 - words)));
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(OpeningPainter old) => old.ms != ms || old.subtitle != subtitle;
}
