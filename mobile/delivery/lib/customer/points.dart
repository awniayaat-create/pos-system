import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/brand.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'auth.dart';
import 'services.dart';
import 'state.dart';

String pointsCount(int n) => count(n, 'نقطة وحدة', 'نقطتين', 'نقاط', 'نقطة');

/// Points: a wall that fills brick by brick until it is worth a free delivery.
class PointsPage extends StatefulWidget {
  const PointsPage({super.key});
  @override
  State<PointsPage> createState() => _PointsPageState();
}

class _PointsPageState extends State<PointsPage> {
  Json? _data;
  ApiError? _error;
  bool _busy = false, _party = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final data = await context.readShop.points();
      if (mounted) setState(() => _data = data);
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Future<void> _redeem() async {
    setState(() => _busy = true);
    try {
      final data = await context.readShop.redeem();
      if (!mounted) return;
      setState(() {
        _data = data;
        _party = true;
      });
      toast(context, 'صار عندك كود توصيل مجاني');
    } on ApiError catch (e) {
      if (mounted) toast(context, e.message, bad: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Scaffold(
      appBar: AppBar(title: const Text('نقاطي'), backgroundColor: _data == null ? null : c.wall, foregroundColor: _data == null ? null : Colors.white, titleTextStyle: TextStyle(fontFamily: 'Plex', fontSize: 18, fontWeight: FontWeight.w700, color: _data == null ? c.ink : Colors.white)),
      body: Stack(children: [
        Loaded(data: _data, error: _error, retry: _load, builder: _page),
        if (_party) const Positioned.fill(child: Confetti()),
      ]),
    );
  }

  Widget _page(Json d) {
    final c = context.c;
    final shop = context.shop;
    final balance = d['balance'] as int, goal = d['goal'] as int, per = d['per_order'] as int;
    final history = (d['history'] as List).cast<Json>();
    final left = goal - balance;
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(padding: const EdgeInsets.only(bottom: 32), children: [
        ClipPath(
          clipper: const Battlement(),
          child: Container(
            color: c.wall,
            padding: const EdgeInsets.fromLTRB(20, 4, 20, 34),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                Rolling('$balance', style: const TextStyle(fontFamily: 'Plex', color: Colors.white, fontSize: 52, height: 1.2, fontWeight: FontWeight.w700)),
                const SizedBox(width: 8),
                const Expanded(child: Padding(padding: EdgeInsets.only(bottom: 9), child: Text('نقطة برصيدك', style: TextStyle(color: Color(0xFFFBE3D9), fontSize: 16)))),
                const Art.light('medal', size: 62),
              ]),
              const SizedBox(height: 12),
              _Wall(balance / goal),
              const SizedBox(height: 10),
              Text(left <= 0 ? 'كمل الحائط! بدل ${pointsCount(goal)} بتوصيل مجاني.' : 'باقيلك ${pointsCount(left)} وتاخذ توصيل مجاني.', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600)),
            ]),
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (!shop.signedIn)
              MainButton('سجل دخولك وابدي تجمع', onTap: () async {
                if (await needAccount(context) && mounted) await _load();
              })
            else
              MainButton('بدلها بتوصيل مجاني', busy: _busy, icon: Icons.redeem_rounded, onTap: left <= 0 ? _redeem : null),
            if (shop.codes.isNotEmpty) ...[
              const Heading('أكوادي', padding: EdgeInsets.fromLTRB(0, 24, 0, 10)),
              for (final code in shop.codes) Padding(padding: const EdgeInsets.only(bottom: 10), child: CodeTicket(code)),
            ],
            const Heading('شلون تشتغل؟', padding: EdgeInsets.fromLTRB(0, 24, 0, 10)),
            Panel(
              child: Column(children: [
                if (per > 0) _Step('bags', 'اطلب واجمع', 'كل طلب يوصلك ينطيك ${pointsCount(per)}.'),
                if (shop.services.contains('wheel')) const _Step('wheel', 'لف العجلة', 'عندك لفة مجانية كل يوم، وبيها نقاط هم.'),
                _Step('scooter', 'بدلها', '${pointsCount(goal)} تصير توصيل مجاني، والكود يبقى ${count(d['code_days'] as int, 'يوم', 'يومين', 'أيام', 'يوم')}.', last: true),
              ]),
            ),
            if (history.isNotEmpty) ...[
              const Heading('حركة نقاطك', padding: EdgeInsets.fromLTRB(0, 24, 0, 10)),
              Panel(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Column(children: [
                  for (final (i, h) in history.indexed) ...[
                    if (i > 0) const Divider(),
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 12),
                      child: Row(children: [
                        Expanded(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text(switch (h['reason']) { 'order' => 'طلب وصلك', 'wheel' => 'عجلة الحظ', _ => 'بدلتها بتوصيل مجاني' }, style: const TextStyle(fontWeight: FontWeight.w600)),
                            Text(day(DateTime.parse('${h['at']}').toLocal()), style: TextStyle(color: c.muted, fontSize: 12.5)),
                          ]),
                        ),
                        Text('${(h['points'] as int) > 0 ? '+' : ''}${h['points']}', textDirection: TextDirection.ltr, style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700, color: (h['points'] as int) > 0 ? c.success : c.muted)),
                      ]),
                    ),
                  ],
                ]),
              ),
            ],
          ]),
        ),
      ]),
    );
  }
}

class _Step extends StatelessWidget {
  const _Step(this.art, this.title, this.text, {this.last = false});
  final String art, title, text;
  final bool last;
  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.only(bottom: last ? 0 : 16),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Container(width: 46, height: 46, alignment: Alignment.center, decoration: BoxDecoration(color: context.c.brandSoft, borderRadius: BorderRadius.circular(15)), child: Art(art, size: 28)),
          const SizedBox(width: 12),
          Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(title, style: const TextStyle(fontWeight: FontWeight.w700)), Text(text, style: TextStyle(color: context.c.muted, height: 1.5, fontSize: 13.5))])),
        ]),
      );
}

/// Three courses of bricks, laid one after the other from the bottom.
class _Wall extends StatelessWidget {
  const _Wall(this.part);
  final double part;
  @override
  Widget build(BuildContext context) => TweenAnimationBuilder<double>(
        tween: Tween(begin: 0, end: part.clamp(0, 1).toDouble()),
        duration: Duration(milliseconds: context.still ? 0 : 1100),
        curve: Curves.easeOutCubic,
        builder: (_, v, _) => CustomPaint(size: const Size(double.infinity, 72), painter: _WallPainter(v)),
      );
}

class _WallPainter extends CustomPainter {
  const _WallPainter(this.part);
  final double part;
  static const _rows = 3, _across = 7;
  @override
  void paint(Canvas canvas, Size size) {
    const gap = 4.0;
    final h = (size.height - gap * (_rows - 1)) / _rows, w = (size.width - gap * (_across - 1)) / _across;
    final laid = part * _rows * _across;
    canvas.clipRect(Offset.zero & size);
    for (var row = 0; row < _rows; row++) {
      for (var i = 0; i < _across; i++) {
        final fill = math.max(0.0, math.min(1.0, laid - row * _across - i));
        // From the right, the way the page reads; every other course is moved half a brick, as walls are.
        final x = size.width - (i + 1) * (w + gap) + gap;
        final half = row.isOdd ? (w + gap) / 2 : 0.0;
        final place = Rect.fromLTRB(i == _across - 1 ? 0 : x - half, 0, i == 0 ? size.width : x + w - half, h).shift(Offset(0, size.height - (row + 1) * h - row * gap));
        RRect brick(Rect r) => RRect.fromRectAndRadius(r, const Radius.circular(5));
        canvas.drawRRect(brick(place), Paint()..color = const Color(0x2EFFFFFF));
        // The last one laid drops into its place.
        if (fill > 0) canvas.drawRRect(brick(place.shift(Offset(0, (fill - 1) * 6))), Paint()..color = Color.lerp(const Color(0xFFEDA52F), const Color(0xFFF7C566), (i * 3 + row * 5) % 7 / 7)!.withValues(alpha: fill));
      }
    }
  }

  @override
  bool shouldRepaint(_WallPainter old) => old.part != part;
}
