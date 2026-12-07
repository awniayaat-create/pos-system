import 'dart:async';

import 'package:material_ui/material_ui.dart';

import 'strings.dart';

/// One step of a guided tour: the part it points at (or the whole screen) and its text keys.
class TourStep {
  const TourStep(this.title, this.body, {this.target});
  final GlobalKey? target;
  final String title, body;
}

/// Shows a guided tour over the screen: the screen is dimmed except the part being explained,
/// with a card that has the text, the step count and back / next / skip. Same idea as UiTour on the web.
Future<void> showTour(BuildContext context, List<TourStep> steps) {
  final closed = Completer<void>();
  late OverlayEntry entry;
  entry = OverlayEntry(builder: (_) => _Tour(steps: steps, onClose: () {
        if (closed.isCompleted) return;
        entry.remove();
        closed.complete();
      }));
  Overlay.of(context).insert(entry);
  return closed.future;
}

class _Tour extends StatefulWidget {
  const _Tour({required this.steps, required this.onClose});
  final List<TourStep> steps;
  final VoidCallback onClose;

  @override
  State<_Tour> createState() => _TourState();
}

class _TourState extends State<_Tour> {
  int _i = 0;

  Rect? _hole(BuildContext context) {
    final box = widget.steps[_i].target?.currentContext?.findRenderObject() as RenderBox?;
    if (box == null || !box.attached || !box.hasSize) return null;
    final overlay = context.findRenderObject() as RenderBox?;
    final at = box.localToGlobal(Offset.zero, ancestor: overlay);
    return (at & box.size).inflate(6);
  }

  @override
  Widget build(BuildContext context) {
    final step = widget.steps[_i];
    final hole = _hole(context);
    final size = MediaQuery.sizeOf(context);
    final last = _i == widget.steps.length - 1;
    // The card sits away from the highlighted part: below it when it is high on the screen, else above.
    final big = hole != null && hole.height > size.height * 0.5;
    final below = !big && (hole == null || hole.center.dy < size.height * 0.45);
    final card = Card(
      elevation: 8,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text(tr(step.title), style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
            Text('${_i + 1} / ${widget.steps.length}', style: Theme.of(context).textTheme.bodySmall),
          ]),
          const SizedBox(height: 6),
          Text(tr(step.body)),
          const SizedBox(height: 6),
          Row(children: [
            if (!last) TextButton(onPressed: widget.onClose, child: Text(tr('tour_skip'))),
            const Spacer(),
            if (_i > 0) TextButton(onPressed: () => setState(() => _i--), child: Text(tr('tour_back'))),
            FilledButton(
              style: FilledButton.styleFrom(minimumSize: const Size(48, 40)),
              onPressed: last ? widget.onClose : () => setState(() => _i++),
              child: Text(tr(last ? 'tour_done' : 'tour_next')),
            ),
          ]),
        ]),
      ),
    );
    return Material(
      type: MaterialType.transparency,
      child: Stack(children: [
        Positioned.fill(
          child: GestureDetector(
            onTap: () {},
            child: TweenAnimationBuilder<Rect?>(
              tween: RectTween(end: hole ?? Rect.fromCenter(center: size.center(Offset.zero), width: 0, height: 0)),
              duration: const Duration(milliseconds: 280),
              curve: Curves.easeInOut,
              builder: (_, r, _) => CustomPaint(painter: _Dim(r)),
            ),
          ),
        ),
        Positioned(
          left: 12,
          right: 12,
          top: below ? ((hole?.bottom ?? size.height * 0.3) + 12).clamp(0, size.height - 220) : null,
          // A large part (the whole hall) keeps the card at the bottom, over it.
          bottom: below ? null : (big ? 24 : (size.height - hole.top + 12).clamp(0, size.height - 220)),
          child: SafeArea(child: Center(child: ConstrainedBox(constraints: const BoxConstraints(maxWidth: 420), child: card))),
        ),
      ]),
    );
  }
}

class _Dim extends CustomPainter {
  _Dim(this.hole);
  final Rect? hole;

  @override
  void paint(Canvas canvas, Size size) {
    final dim = Path()..addRect(Offset.zero & size);
    if (hole != null && !hole!.isEmpty) {
      final cut = Path()..addRRect(RRect.fromRectAndRadius(hole!, const Radius.circular(12)));
      canvas.drawPath(Path.combine(PathOperation.difference, dim, cut), Paint()..color = const Color(0xA60F172A));
      canvas.drawRRect(RRect.fromRectAndRadius(hole!, const Radius.circular(12)), Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2
        ..color = Colors.white);
    } else {
      canvas.drawPath(dim, Paint()..color = const Color(0xA60F172A));
    }
  }

  @override
  bool shouldRepaint(_Dim old) => old.hole != hole;
}
