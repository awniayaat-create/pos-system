import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

/// The flash of the mark, round its own middle.
const flash = [Offset(3, -13), Offset(-9, 2.5), Offset(-1, 2.5), Offset(-3, 13), Offset(9, -2.5), Offset(1, -2.5)];

/// The app's mark: the letter و as a comet of light, a flash in its eye. [t] draws it, tail first.
class WameedMark extends StatelessWidget {
  const WameedMark({super.key, this.size = 96, this.t = 1, this.color = Colors.white, this.bolt = const Color(0xFFFFC629)});
  final double size, t;
  final Color color, bolt;
  @override
  Widget build(BuildContext context) => CustomPaint(size: Size.square(size), painter: MarkPainter(t: t, color: color, bolt: bolt));
}

class MarkPainter extends CustomPainter {
  const MarkPainter({this.t = 1, required this.color, required this.bolt});
  final double t;
  final Color color, bolt;

  static const _eye = Offset(54, 36);

  @override
  void paint(Canvas canvas, Size size) {
    canvas
      ..save()
      ..scale(size.width / 100);
    // From the tip of the tail, round the head and back: the light arrives.
    final drawn = Curves.easeInOutCubic.transform((t / .72).clamp(0, 1));
    if (drawn > 0) {
      final letter = Path()
        ..fillType = PathFillType.evenOdd
        ..moveTo(54, 6)
        ..arcToPoint(const Offset(84, 36), radius: const Radius.circular(30))
        ..cubicTo(84, 66, 58, 90, 14, 95)
        ..cubicTo(36, 84, 49, 75, 54.5, 65.99)
        ..arcToPoint(const Offset(54, 6), radius: const Radius.circular(30), largeArc: true)
        ..close()
        ..addOval(Rect.fromCircle(center: _eye, radius: 18));
      if (drawn == 1) {
        canvas.drawPath(letter, Paint()..color = color);
      } else {
        Path wedge(double from, double sweep) => Path()
          ..moveTo(_eye.dx, _eye.dy)
          ..arcTo(Rect.fromCircle(center: _eye, radius: 90), from, -math.min(sweep, math.pi * 1.9999), false)
          ..close();
        // The tail runs under the head: it is drawn alone until the pen reaches the head.
        const tail = math.pi * .39;
        final pen = drawn * (tail + math.pi * 2);
        final head = Path()..addOval(Rect.fromCircle(center: _eye, radius: 30.4));
        canvas
          ..save()
          ..clipPath(Path.combine(PathOperation.difference, wedge(math.pi * .72, math.min(pen, tail + .02)), head))
          ..drawPath(letter, Paint()..color = color)
          ..restore();
        if (pen > tail) {
          canvas
            ..save()
            ..clipPath(wedge(math.pi * .33, pen - tail))
            ..drawPath(letter, Paint()..color = color)
            ..restore();
        }
      }
    }
    // Then the flash: a ring of light goes out as it lands.
    final f = ((t - .72) / .28).clamp(0.0, 1.0);
    if (f > 0) {
      if (f < 1) canvas.drawCircle(_eye, 18 + 34 * f, Paint()..color = bolt.withValues(alpha: .5 * (1 - f)));
      final s = Curves.easeOutBack.transform(f) * 1.05;
      canvas
        ..translate(_eye.dx, _eye.dy)
        ..scale(s)
        ..drawPath(Path()..addPolygon(flash, true), Paint()..color = bolt);
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(MarkPainter old) => old.t != t || old.color != color || old.bolt != bolt;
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
