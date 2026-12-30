import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

/// The flash of the mark, round its own middle.
const flash = [Offset(3, -13), Offset(-9, 2.5), Offset(-1, 2.5), Offset(-3, 13), Offset(9, -2.5), Offset(1, -2.5)];

/// The app's mark: the letter و as a comet of light, a flash in its eye. [t] writes it, as a hand would.
class WameedMark extends StatelessWidget {
  const WameedMark({super.key, this.size = 96, this.t = 1, this.color = Colors.white, this.bolt = const Color(0xFFFFC629)});
  final double size, t;
  final Color color, bolt;
  @override
  Widget build(BuildContext context) => CustomPaint(size: Size.square(size), painter: MarkPainter(t: t, color: color, bolt: bolt));
}

class MarkPainter extends CustomPainter {
  const MarkPainter({this.t = 1, required this.color, required this.bolt, this.pen, this.land});

  /// The whole drawing, 0 to 1. [pen] and [land] take over its two halves: how much is written, and how far the flash is.
  final double t;
  final double? pen, land;
  final Color color, bolt;

  static const eye = Offset(54, 36);

  /// Where the pen passes from the circle to the tail.
  static const turn = .55;

  /// The way the letter is written: from the foot of the circle, round it, and down to the end of the tail.
  static final _stroke = () {
    final p = Path()
      ..addArc(Rect.fromCircle(center: eye, radius: 24), math.pi * .5, math.pi * 1.5)
      ..moveTo(78, 36)
      ..cubicTo(78, 62, 55, 83, 10, 97);
    return p.computeMetrics().toList();
  }();

  static Path _written(double from, double to, {required bool tail}) {
    final m = _stroke[tail ? 1 : 0];
    final start = tail ? turn : 0.0, span = tail ? 1 - turn : turn;
    double at(double v) => ((v - start) / span).clamp(0.0, 1.0) * m.length;
    return at(to) > at(from) ? m.extractPath(at(from), at(to)) : Path();
  }

  static final _letter = Path()
    ..fillType = PathFillType.evenOdd
    ..moveTo(54, 6)
    ..arcToPoint(const Offset(84, 36), radius: const Radius.circular(30))
    ..cubicTo(84, 66, 58, 90, 14, 95)
    ..cubicTo(36, 84, 49, 75, 54.5, 65.99)
    ..arcToPoint(const Offset(54, 6), radius: const Radius.circular(30), largeArc: true)
    ..close()
    ..addOval(Rect.fromCircle(center: eye, radius: 18));

  @override
  void paint(Canvas canvas, Size size) {
    canvas
      ..save()
      ..scale(size.width / 100);
    final drawn = pen ?? Curves.easeInOutCubic.transform((t / .72).clamp(0, 1));
    if (drawn >= 1) {
      canvas.drawPath(_letter, Paint()..color = color);
    } else if (drawn > 0) {
      Paint line(double w, Color c, BlendMode mode) => Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = w
        ..color = c
        ..blendMode = mode;
      const all = Rect.fromLTRB(0, 0, 100, 100);
      canvas
        ..saveLayer(all, Paint())
        ..drawPath(_letter, Paint()..color = color);
      // Wide strokes for the tail, kept off the foot of the circle beside it.
      final beside = Path()
        ..fillType = PathFillType.evenOdd
        ..addRect(all)
        ..addRect(const Rect.fromLTRB(20, 30, 53.6, 66));
      void write(double from, Paint ring, Paint wide) {
        canvas
          ..drawPath(_written(from, drawn, tail: false), ring)
          ..save()
          ..clipPath(beside)
          ..drawPath(_written(from, drawn, tail: true), wide)
          ..restore();
      }

      // Just written, it still shines: each layer is a little shorter than the last.
      final ring = line(14, bolt.withValues(alpha: .13), BlendMode.srcATop), wide = line(34, bolt.withValues(alpha: .13), BlendMode.srcATop);
      for (var i = 0; i < 24; i++) {
        write(drawn - .2 * (1 - i / 24), ring, wide);
      }
      // Only what the pen has passed.
      canvas.saveLayer(all, Paint()..blendMode = BlendMode.dstIn);
      write(0, line(13.4, Colors.white, BlendMode.srcOver), line(34, Colors.white, BlendMode.srcOver));
      if (drawn > turn) canvas.drawRect(const Rect.fromLTRB(70, 34.5, 86, 36.5), Paint()..color = Colors.white);
      canvas
        ..restore()
        ..restore();
    }
    // Then the flash: a ring of light goes out as it lands.
    final f = land ?? ((t - .72) / .28).clamp(0.0, 1.0);
    if (f > 0) {
      if (f < 1) canvas.drawCircle(eye, 18 + 34 * f, Paint()..color = bolt.withValues(alpha: .5 * (1 - f)));
      final s = Curves.easeOutBack.transform(f) * 1.05;
      canvas
        ..translate(eye.dx, eye.dy)
        ..scale(s)
        ..drawPath(Path()..addPolygon(flash, true), Paint()..color = bolt);
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(MarkPainter old) => old.t != t || old.pen != pen || old.land != land || old.color != color || old.bolt != bolt;
}

/// Ends a coloured header in one sweep, the way the mark's tail runs: full on the right, lifting to the left.
class Sweep extends CustomClipper<Path> {
  const Sweep({this.depth = 18});
  final double depth;
  @override
  Path getClip(Size size) => Path()
    ..lineTo(0, size.height - depth)
    ..cubicTo(size.width * .3, size.height - depth * .1, size.width * .62, size.height + depth * .12, size.width, size.height - depth * .45)
    ..lineTo(size.width, 0)
    ..close();

  @override
  bool shouldReclip(Sweep old) => old.depth != depth;
}

/// Slanted beams of light, faint, over large coloured surfaces.
class Beams extends CustomPainter {
  const Beams(this.color);
  final Color color;
  @override
  void paint(Canvas canvas, Size size) {
    canvas.clipRect(Offset.zero & size);
    final p = Paint()..color = color, lean = size.height * .55;
    for (final (at, wide) in const [(-.12, .16), (.12, .05), (.34, .24), (.68, .07), (.84, .18)]) {
      final x = at * size.width, w = wide * size.width;
      canvas.drawPath(Path()..addPolygon([Offset(x + lean, 0), Offset(x + w + lean, 0), Offset(x + w, size.height), Offset(x, size.height)], true), p);
    }
  }

  @override
  bool shouldRepaint(Beams old) => old.color != color;
}
