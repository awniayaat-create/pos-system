import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import 'theme.dart';

/// The app's mark: a citadel tower whose gate is a map pin. [t] builds it, course by course.
class QalaaMark extends StatelessWidget {
  const QalaaMark({super.key, this.size = 96, this.t = 1, this.color = Colors.white, this.gate = const Color(0xFFB5402A)});
  final double size, t;
  final Color color, gate;
  @override
  Widget build(BuildContext context) => CustomPaint(size: Size.square(size), painter: MarkPainter(t: t, color: color, gate: gate));
}

class MarkPainter extends CustomPainter {
  const MarkPainter({this.t = 1, required this.color, required this.gate});
  final double t;
  final Color color, gate;

  /// A stretch of the build, eased.
  double _part(double from, double to) => Curves.easeOutBack.transform(((t - from) / (to - from)).clamp(0, 1));

  @override
  void paint(Canvas canvas, Size size) {
    final u = size.width / 100;
    final stone = Paint()..color = color;
    Rect r(double x, double y, double w, double h) => Rect.fromLTWH(x * u, y * u, w * u, h * u);
    RRect rr(double x, double y, double w, double h, [double radius = 3]) => RRect.fromRectAndRadius(r(x, y, w, h), Radius.circular(radius * u));

    // The wall rises from the ground.
    final wall = _part(0, .45);
    if (wall > 0) {
      canvas
        ..save()
        ..clipRect(r(0, 0, 100, 90))
        ..translate(0, (1 - wall) * 62 * u);
      final body = Path()
        ..moveTo(25 * u, 42 * u)
        ..lineTo(75 * u, 42 * u)
        ..lineTo(80 * u, 86 * u)
        ..quadraticBezierTo(80 * u, 90 * u, 76 * u, 90 * u)
        ..lineTo(24 * u, 90 * u)
        ..quadraticBezierTo(20 * u, 90 * u, 20 * u, 86 * u)
        ..close();
      canvas
        ..drawPath(body, stone)
        ..restore();
    }
    // Then the ledge and the three merlons, one after the other.
    final ledge = _part(.35, .6);
    if (ledge > 0) canvas.drawRRect(rr(50 - 34 * ledge, 31, 68 * ledge, 13), stone);
    for (final (i, x) in const [16.0, 41.0, 66.0].indexed) {
      final m = _part(.5 + i * .09, .72 + i * .09);
      if (m > 0) canvas.drawRRect(rr(x, 36 - 24 * m, 18, 24 * m), stone);
    }
    // Last the gate: a map pin, point down.
    final g = _part(.72, 1);
    if (g > 0) {
      canvas
        ..save()
        ..translate(50 * u, 84 * u)
        ..scale(g);
      final pin = Path()
        ..moveTo(0, 0)
        ..cubicTo(-5 * u, -7 * u, -13 * u, -12 * u, -13 * u, -21 * u)
        ..arcToPoint(Offset(13 * u, -21 * u), radius: Radius.circular(13 * u))
        ..cubicTo(13 * u, -12 * u, 5 * u, -7 * u, 0, 0)
        ..close();
      canvas
        ..drawPath(pin, Paint()..color = gate)
        ..drawCircle(Offset(0, -21 * u), 5 * u, stone)
        ..restore();
    }
  }

  @override
  bool shouldRepaint(MarkPainter old) => old.t != t || old.color != color || old.gate != gate;
}

/// Cuts battlements into the lower edge: the citadel wall, wherever the brand colour ends.
class Battlement extends CustomClipper<Path> {
  const Battlement({this.tooth = 13, this.depth = 9});
  final double tooth, depth;
  @override
  Path getClip(Size size) {
    // Whole teeth, starting and ending on a full one.
    final n = math.max(3, (size.width / tooth).round()) | 1;
    final w = size.width / n;
    final path = Path()..moveTo(0, 0);
    path.lineTo(0, size.height);
    for (var i = 0; i < n; i++) {
      final y = i.isEven ? size.height : size.height - depth;
      path
        ..lineTo(w * i, y)
        ..lineTo(w * (i + 1), y);
    }
    path
      ..lineTo(size.width, 0)
      ..close();
    return path;
  }

  @override
  bool shouldReclip(Battlement old) => old.tooth != tooth || old.depth != depth;
}

/// The opening: the tower is built, then the name comes in.
class Opening extends StatefulWidget {
  const Opening({super.key, required this.onDone, this.subtitle = 'اللي تشتهيه يوصل لباب بيتك', this.name = 'القلعة'});
  final VoidCallback onDone;
  final String name, subtitle;
  @override
  State<Opening> createState() => _OpeningState();
}

class _OpeningState extends State<Opening> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1700));
  bool _started = false;
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    if (context.still) _c.value = 1;
    _c.forward().whenComplete(() => Future.delayed(const Duration(milliseconds: 250), () => mounted ? widget.onDone() : null));
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Palette.day.brand,
        body: Center(
          child: AnimatedBuilder(
            animation: _c,
            builder: (_, _) {
              final words = Curves.easeOutCubic.transform(((_c.value - .6) / .4).clamp(0, 1));
              return Column(mainAxisSize: MainAxisSize.min, children: [
                QalaaMark(size: 128, t: (_c.value / .8).clamp(0, 1)),
                const SizedBox(height: 14),
                Opacity(
                  opacity: words,
                  child: Transform.translate(
                    offset: Offset(0, 14 * (1 - words)),
                    child: Column(children: [
                      Text(widget.name, style: const TextStyle(fontSize: 38, height: 1.3, fontWeight: FontWeight.w700, color: Colors.white)),
                      Text(widget.subtitle, style: const TextStyle(fontSize: 15, color: Color(0xFFFBE3D9))),
                    ]),
                  ),
                ),
              ]);
            },
          ),
        ),
      );
}
