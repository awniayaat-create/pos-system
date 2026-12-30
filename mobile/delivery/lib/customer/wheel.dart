import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'auth.dart';
import 'services.dart';
import 'state.dart';

/// The wheel of luck: one turn a day. The server draws the prize; the wheel stops on it.
class WheelPage extends StatefulWidget {
  const WheelPage({super.key});
  @override
  State<WheelPage> createState() => _WheelPageState();
}

class _WheelPageState extends State<WheelPage> with SingleTickerProviderStateMixin {
  late final _turn = AnimationController(vsync: this, duration: const Duration(milliseconds: 5200));
  Animation<double> _angle = const AlwaysStoppedAnimation(0);
  Json? _data;
  ApiError? _error;
  Json? _today;
  bool _busy = false, _party = false;
  int _peg = 0;
  Timer? _clock;

  List<Json> get _prizes => (_data!['prizes'] as List).cast<Json>();
  double get _slice => 2 * math.pi / _prizes.length;

  @override
  void initState() {
    super.initState();
    _turn.addListener(_tick);
    _clock = Timer.periodic(const Duration(seconds: 30), (_) {
      if (!mounted || _today == null || _busy) return;
      DateTime.parse('${_data!['next_at']}').isBefore(DateTime.now()) ? _load() : setState(() {});
    });
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _clock?.cancel();
    _turn.dispose();
    super.dispose();
  }

  /// A click for every peg that passes the pointer.
  void _tick() {
    final peg = (_angle.value / _slice).floor();
    if (peg != _peg) HapticFeedback.selectionClick();
    _peg = peg;
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final data = await context.readShop.api.get('market/wheel');
      if (!mounted) return;
      setState(() {
        _data = data;
        _today = data['today'] as Json?;
        if (_today != null) _angle = AlwaysStoppedAnimation(_stopAt(_today!));
      });
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  /// The angle that brings the prize's slice under the pointer.
  double _stopAt(Json spin) {
    var i = _prizes.indexWhere((p) => p['id'] == spin['prize_id']);
    if (i < 0) i = _prizes.indexWhere((p) => p['label'] == spin['label']);
    return -math.max(0, i) * _slice;
  }

  Future<void> _spin() async {
    if (!await needAccount(context) || !mounted) return;
    setState(() => _busy = true);
    try {
      final spin = (await context.readShop.spin())['spin'] as Json;
      if (!mounted) return;
      final from = _angle.value % (2 * math.pi);
      // Not always dead centre: it looks thrown, but stays inside the slice.
      final to = _stopAt(spin) + (math.Random().nextDouble() - .5) * _slice * .6;
      final end = to + 2 * math.pi * 7;
      if (context.still) {
        setState(() => _angle = AlwaysStoppedAnimation(end));
      } else {
        setState(() => _angle = Tween(begin: from, end: end).animate(CurvedAnimation(parent: _turn, curve: const Cubic(.12, .62, .1, 1))));
        await _turn.forward(from: 0).orCancel;
      }
      if (!mounted) return;
      final won = spin['kind'] != 'none';
      HapticFeedback.heavyImpact();
      setState(() {
        _today = spin;
        _party = won;
        _busy = false;
      });
      await _show(spin);
    } on ApiError catch (e) {
      if (mounted) {
        toast(context, e.message, bad: true);
        setState(() => _busy = false);
      }
    } on TickerCanceled {
      // Left the page while it turned; the prize is kept all the same.
    }
  }

  Future<void> _show(Json spin) => sheet<void>(
        context,
        (context) => SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(24, 12, 24, 28),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Floating(child: Container(width: 120, height: 120, alignment: Alignment.center, decoration: BoxDecoration(color: context.c.brandSoft, shape: BoxShape.circle), child: Art(_artOf('${spin['kind']}'), size: 74))),
            const SizedBox(height: 14),
            Text(switch (spin['kind']) { 'none' => 'حظ أوفر المرة الجاية', _ => 'مبروك! ربحت ${spin['label']}' }, textAlign: TextAlign.center, style: const TextStyle(fontSize: 21, fontWeight: FontWeight.w700)),
            const SizedBox(height: 6),
            Text(
              switch (spin['kind']) { 'code' => 'كودك محفوظ، وتلكاه جاهز بالسلة.', 'points' => 'انضافت لرصيدك بصفحة نقاطي.', _ => 'ارجع باچر، عندك لفة جديدة كل يوم.' },
              textAlign: TextAlign.center,
              style: TextStyle(color: context.c.muted, height: 1.6),
            ),
            if (spin['code'] case final Json code) ...[const SizedBox(height: 16), CodeTicket(code)],
            const SizedBox(height: 20),
            MainButton('تمام', onTap: () => Navigator.pop(context)),
          ]),
        ),
      );

  static String _artOf(String kind) => switch (kind) { 'code' => 'scooter', 'points' => 'medal', _ => 'wheel' };

  String get _wait {
    final left = DateTime.parse('${_data!['next_at']}').difference(DateTime.now());
    final h = left.inHours, m = math.max(1, left.inMinutes % 60);
    return ['بعد', if (h > 0) count(h, 'ساعة', 'ساعتين', 'ساعات', 'ساعة'), if (h > 0) 'و', minutesCount(m)].join(' ').replaceFirst('و ', 'و');
  }

  @override
  Widget build(BuildContext context) {
    const paper = Color(0xFFFBE3D9);
    return Scaffold(
      backgroundColor: const Color(0xFF3A130B),
      extendBodyBehindAppBar: true,
      appBar: AppBar(backgroundColor: Colors.transparent, foregroundColor: Colors.white, systemOverlayStyle: SystemUiOverlayStyle.light, titleTextStyle: const TextStyle(fontFamily: 'Plex', fontSize: 18, fontWeight: FontWeight.w700, color: Colors.white), title: const Text('عجلة الحظ')),
      body: DecoratedBox(
        decoration: const BoxDecoration(gradient: RadialGradient(center: Alignment(0, -.1), radius: 1.05, colors: [Color(0xFF9A3522), Color(0xFF5B1D11), Color(0xFF34110A)], stops: [0, .55, 1])),
        child: _data == null
            ? (_error == null ? const Center(child: CircularProgressIndicator(color: Colors.white)) : ColoredBox(color: context.c.bg, child: Loaded(data: null, error: _error, retry: _load, builder: (_) => const SizedBox())))
            : Stack(fit: StackFit.expand, children: [
                SafeArea(
                  child: Column(children: [
                    const SizedBox(height: 62),
                    Text(_today == null || _busy ? 'لفة مجانية كل يوم' : 'لفتك الجاية $_wait', textAlign: TextAlign.center, style: const TextStyle(color: paper, fontSize: 16)),
                    Expanded(child: Padding(padding: const EdgeInsets.all(18), child: Center(child: AspectRatio(aspectRatio: 1, child: _wheel())))),
                    if (_today != null && !_busy)
                      Padding(
                        padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
                        child: Pressable(
                          onTap: () => _show(_today!),
                          child: Container(
                            padding: const EdgeInsets.all(14),
                            decoration: BoxDecoration(color: Colors.white.withValues(alpha: .12), borderRadius: BorderRadius.circular(18)),
                            child: Row(children: [
                              Art.light(_artOf('${_today!['kind']}'), size: 34),
                              const SizedBox(width: 12),
                              Expanded(child: Text(_today!['kind'] == 'none' ? 'اليوم: حظ أوفر' : 'ربحت اليوم: ${_today!['label']}', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700))),
                              const Icon(Icons.chevron_right_rounded, color: Colors.white),
                            ]),
                          ),
                        ),
                      )
                    else
                      Padding(
                        padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
                        child: Pressable(
                          haptic: true,
                          onTap: _busy ? null : _spin,
                          child: AnimatedOpacity(
                            opacity: _busy ? .55 : 1,
                            duration: const Duration(milliseconds: 200),
                            child: Container(height: 58, alignment: Alignment.center, decoration: BoxDecoration(color: Palette.day.gold, borderRadius: BorderRadius.circular(18)), child: Text(_busy ? 'تدور...' : 'لف العجلة', style: const TextStyle(color: Color(0xFF2B1B17), fontSize: 18, fontWeight: FontWeight.w700))),
                          ),
                        ),
                      ),
                    const Padding(padding: EdgeInsets.only(bottom: 14), child: Text('اللعب مجاني، وما يحتاج تشتري شي', style: TextStyle(color: Color(0xFFD9A697), fontSize: 12.5))),
                  ]),
                ),
                if (_party) const Confetti(),
              ]),
      ),
    );
  }

  Widget _wheel() => LayoutBuilder(builder: (context, box) {
        final size = box.maxWidth, slice = _slice;
        return Semantics(
          label: 'العجلة: ${_prizes.map((p) => p['label']).join('، ')}',
          child: ExcludeSemantics(
            child: Stack(alignment: Alignment.center, children: [
              CustomPaint(size: Size.square(size), painter: const _Rim()),
              AnimatedBuilder(
                animation: _turn,
                builder: (_, child) => Transform.rotate(angle: _angle.value, child: child),
                child: Stack(alignment: Alignment.center, children: [
                  CustomPaint(size: Size.square(size), painter: _Slices([for (final p in _prizes) '${p['kind']}'])),
                  for (final (i, p) in _prizes.indexed)
                    Transform.rotate(
                      angle: i * slice,
                      child: SizedBox.square(
                        dimension: size,
                        child: Align(
                          alignment: Alignment.topCenter,
                          child: Padding(
                            padding: EdgeInsets.only(top: size * .115),
                            child: SizedBox(
                              width: math.min(size * .3, 2 * size * .3 * math.sin(math.min(slice, math.pi) / 2)),
                              child: Column(mainAxisSize: MainAxisSize.min, children: [
                                Art(p['kind'] == 'none' ? 'star' : _artOf('${p['kind']}'), size: size * .085, color: _Slices.ink(i, '${p['kind']}')),
                                Text('${p['label']}', maxLines: 2, textAlign: TextAlign.center, overflow: TextOverflow.ellipsis, textScaler: TextScaler.noScaling, style: TextStyle(fontSize: size * .037, height: 1.3, fontWeight: FontWeight.w700, color: _Slices.ink(i, '${p['kind']}'))),
                              ]),
                            ),
                          ),
                        ),
                      ),
                    ),
                ]),
              ),
              // The hub: the citadel's tower.
              Container(
                width: size * .19,
                height: size * .19,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: Palette.day.brand, shape: BoxShape.circle, border: Border.all(color: Palette.day.gold, width: 4), boxShadow: const [BoxShadow(color: Color(0x55000000), blurRadius: 12, offset: Offset(0, 4))]),
                child: Art.light('castle', size: size * .11),
              ),
              Align(
                alignment: Alignment.topCenter,
                child: AnimatedBuilder(
                  animation: _turn,
                  builder: (_, child) {
                    // The pegs push the pointer as they pass.
                    final at = (_angle.value / slice) % 1;
                    final push = _turn.isAnimating ? math.pow(1 - (2 * at - 1).abs(), 3) * .35 : 0.0;
                    return Transform.rotate(angle: -push.toDouble(), alignment: Alignment.topCenter, child: child);
                  },
                  child: CustomPaint(size: Size(size * .1, size * .115), painter: const _Pointer()),
                ),
              ),
            ]),
          ),
        );
      });
}

/// A round wall with its battlements, and a lamp on each.
class _Rim extends CustomPainter {
  const _Rim();
  @override
  void paint(Canvas canvas, Size size) {
    final o = size.center(Offset.zero), r = size.width / 2;
    canvas.drawCircle(o + const Offset(0, 8), r * .96, Paint()..color = const Color(0x66000000)..maskFilter = const MaskFilter.blur(BlurStyle.normal, 18));
    const teeth = 24;
    final brick = Paint()..color = const Color(0xFFB5402A);
    canvas.drawCircle(o, r * .955, brick);
    for (var i = 0; i < teeth; i++) {
      canvas
        ..save()
        ..translate(o.dx, o.dy)
        ..rotate(2 * math.pi * (i + .5) / teeth)
        ..drawRRect(RRect.fromRectAndRadius(Rect.fromCenter(center: Offset(0, -r * .955), width: r * .135, height: r * .09), Radius.circular(r * .015)), brick)
        ..drawCircle(Offset(0, -r * .935), r * .017, Paint()..color = i.isEven ? const Color(0xFFFFE3AE) : const Color(0xFFEDA52F))
        ..restore();
    }
    canvas.drawCircle(o, r * .905, Paint()..color = const Color(0xFF7A2617));
  }

  @override
  bool shouldRepaint(_Rim old) => false;
}

class _Slices extends CustomPainter {
  const _Slices(this.kinds);
  final List<String> kinds;

  static Color _fill(int i, String kind) => switch (kind) {
        'code' => const Color(0xFFEDA52F),
        'points' => const Color(0xFFC95339),
        _ => i % 4 == 0 ? const Color(0xFFFAF0E4) : const Color(0xFFF3E1CE),
      };
  static Color ink(int i, String kind) => switch (kind) { 'points' => Colors.white, 'code' => const Color(0xFF3A1A0A), _ => const Color(0xFF86604F) };

  @override
  void paint(Canvas canvas, Size size) {
    final o = size.center(Offset.zero), r = size.width / 2 * .885, a = 2 * math.pi / kinds.length;
    final line = Paint()
      ..color = const Color(0xFF7A2617)
      ..strokeWidth = 2.5;
    for (final (i, k) in kinds.indexed) {
      canvas.drawArc(Rect.fromCircle(center: o, radius: r), -math.pi / 2 + (i - .5) * a, a, true, Paint()..color = _fill(i, k));
    }
    for (var i = 0; i < kinds.length; i++) {
      final d = Offset.fromDirection(-math.pi / 2 + (i - .5) * a);
      canvas
        ..drawLine(o, o + d * r, line)
        ..drawCircle(o + d * r * .985, r * .018, Paint()..color = const Color(0xFFFFE3AE));
    }
  }

  @override
  bool shouldRepaint(_Slices old) => old.kinds.join() != kinds.join();
}

class _Pointer extends CustomPainter {
  const _Pointer();
  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width, h = size.height;
    final path = Path()
      ..moveTo(w * .5, h)
      ..lineTo(w * .06, h * .3)
      ..arcToPoint(Offset(w * .94, h * .3), radius: Radius.circular(w * .5))
      ..close();
    canvas
      ..drawShadow(path, Colors.black, 5, false)
      ..drawPath(path, Paint()..color = const Color(0xFFFFE3AE))
      ..drawCircle(Offset(w * .5, h * .33), w * .16, Paint()..color = const Color(0xFF7A2617));
  }

  @override
  bool shouldRepaint(_Pointer old) => false;
}
