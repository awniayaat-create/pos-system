import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/services.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/map.dart';
import '../core/models.dart';
import '../core/print/printer_page.dart';
import '../core/print/slips.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'cart.dart';
import 'home.dart';
import 'problem.dart';
import 'repeats.dart';
import 'state.dart';

/// The order from "sent" to the door: live map, stages, the driver, and the rating at the end.
class TrackingPage extends StatefulWidget {
  const TrackingPage({super.key, required this.order, this.celebrate = false});
  final Order order;

  /// Just placed.
  final bool celebrate;
  @override
  State<TrackingPage> createState() => _TrackingPageState();
}

class _TrackingPageState extends State<TrackingPage> with WidgetsBindingObserver {
  late Order _order = widget.order;
  Timer? _timer;
  bool _party = false, _offline = false, _busy = false;

  @override
  void initState() {
    super.initState();
    _party = widget.celebrate;
    WidgetsBinding.instance.addObserver(this);
    _refresh();
    _schedule();
  }

  /// Quick while the scooter moves, calmer while the kitchen works.
  void _schedule() {
    _timer?.cancel();
    if (!_order.active) return;
    _timer = Timer(Duration(seconds: _order.stage == Stage.out ? 5 : 8), () async {
      await _refresh();
      if (mounted) _schedule();
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _refresh();
      _schedule();
    } else if (state == AppLifecycleState.paused) {
      _timer?.cancel();
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _refresh() async {
    try {
      final o = await context.readShop.order(_order.uuid);
      if (!mounted) return;
      if (o.stage != _order.stage) {
        HapticFeedback.mediumImpact();
        if (o.stage == Stage.delivered) _party = true;
      }
      setState(() {
        _order = o;
        _offline = false;
      });
    } on ApiError {
      if (mounted) setState(() => _offline = true);
    }
  }

  Future<void> _problem() async {
    final o = await go<Order>(context, ProblemPage(_order));
    if (o != null && mounted) setState(() => _order = o);
  }

  Future<void> _cancel() async {
    final shop = context.readShop;
    final why = await sheet<String>(
      context,
      (context) => ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(20, 8, 20, 24), children: [
        const Text('ليش تلغي الطلب؟', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
        const SizedBox(height: 8),
        for (final w in const ['طلبت بالغلط', 'أريد أغير الطلب', 'تأخر المحل بالرد', 'سبب ثاني']) ListTile(contentPadding: EdgeInsets.zero, title: Text(w), trailing: const Icon(Icons.chevron_right_rounded), onTap: () => Navigator.pop(context, w)),
        const SizedBox(height: 8),
        MainButton('خلي الطلب', onTap: () => Navigator.pop(context)),
      ]),
    );
    if (why == null || !mounted) return;
    setState(() => _busy = true);
    try {
      final o = await shop.cancel(_order.uuid, why);
      if (mounted) setState(() => _order = o);
    } on ApiError catch (e) {
      if (mounted) toast(context, e.message, bad: true);
      _refresh();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final shop = context.shop;
    final o = _order;
    final map = o.active && !o.pickup && o.at != null && o.storeAt != null;
    final phone = o.storePhone ?? shop.supportPhone;
    final head = MediaQuery.sizeOf(context).height * (map ? .44 : .34);
    return Scaffold(
      body: Stack(children: [
        Positioned.fill(
          child: SingleChildScrollView(
            child: Stack(children: [
              SizedBox(height: head, child: AnimatedSwitcher(duration: const Duration(milliseconds: 500), child: map ? _RideMap(order: o, tiles: shop.mapTiles) : _Scene(order: o))),
              Padding(
                padding: EdgeInsets.only(top: head - 26),
                child: Container(
                  decoration: BoxDecoration(color: c.bg, borderRadius: const BorderRadius.vertical(top: Radius.circular(28))),
                  padding: const EdgeInsets.fromLTRB(20, 22, 20, 0),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          AnimatedSwitcher(duration: const Duration(milliseconds: 300), layoutBuilder: (now, old) => Stack(alignment: AlignmentDirectional.centerStart, children: [...old, ?now]), child: Text(o.title, key: ValueKey(o.stage), style: const TextStyle(fontSize: 23, height: 1.35, fontWeight: FontWeight.w700))),
                          Text(_subtitle(o), style: TextStyle(color: c.muted)),
                        ]),
                      ),
                      if (o.active && o.arrivesAt != null && o.dueAt == null) _Eta(o.arrivesAt!),
                    ]),
                    const SizedBox(height: 18),
                    if (o.stage != Stage.cancelled) StageBar(o),
                    if (_offline) Padding(padding: const EdgeInsets.only(top: 12), child: Tag('ماكو اتصال، نحاول مرة ثانية', icon: Icons.wifi_off_rounded, color: c.danger)),
                    if (o.driverName != null && o.stage == Stage.out) ...[
                      const SizedBox(height: 18),
                      Rise(
                        child: Panel(
                          child: Row(children: [
                            CircleAvatar(radius: 25, backgroundColor: c.brandSoft, child: Text(o.driverName!.characters.first, style: TextStyle(color: c.brand, fontSize: 20, fontWeight: FontWeight.w700))),
                            const SizedBox(width: 12),
                            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(o.driverName!, style: const TextStyle(fontWeight: FontWeight.w700)), Text('السايق مالتك', style: TextStyle(color: c.muted, fontSize: 13))])),
                            if (o.driverPhone != null) RoundButton(Icons.call_rounded, label: 'اتصل بالسايق', color: Colors.white, background: c.successFill, size: 48, onTap: () => dial(context, o.driverPhone!)),
                          ]),
                        ),
                      ),
                    ],
                    if (o.stage == Stage.delivered) ...[const SizedBox(height: 18), RatingCard(order: o, onDone: (v) => setState(() => _order = v))],
                    if (o.problem != null) ...[const SizedBox(height: 18), ProblemCard(o.problem!)],
                    const SizedBox(height: 18),
                    _Details(o),
                    const SizedBox(height: 14),
                    if (phone != null) QuietButton(o.errand ? 'اتصل بينا' : 'اتصل بالمحل', icon: Icons.call_outlined, onTap: () => dial(context, phone)),
                    if (o.stage != Stage.cancelled) ...[const SizedBox(height: 10), QuietButton('اطبع الوصل أو احفظه PDF', icon: Icons.print_outlined, onTap: () => printReceipt(context, context.readShop.prefs, orderSlip(o)))],
                    if (!o.active && o.storeId != null) ...[const SizedBox(height: 10), ReorderButton(o)],
                    if (o.storeId != null && o.stage != Stage.cancelled && shop.services.contains('repeat')) ...[const SizedBox(height: 10), QuietButton('كرره كل أسبوع', icon: Icons.event_repeat_rounded, onTap: () => go<void>(context, RepeatPage(o)))],
                    if (o.problem?['state'] != 'solved' && DateTime.now().difference(o.placedAt).inDays < 14) ...[const SizedBox(height: 10), QuietButton(o.problem == null ? 'عندي مشكلة' : 'ضيف على المشكلة', icon: Icons.report_gmailerrorred_rounded, onTap: _problem)],
                    if (o.canCancel) Padding(padding: const EdgeInsets.only(top: 6), child: TextButton(onPressed: _busy ? null : _cancel, child: Text('ألغي الطلب', style: TextStyle(color: c.danger)))),
                    SizedBox(height: 24 + MediaQuery.paddingOf(context).bottom),
                  ]),
                ),
              ),
            ]),
          ),
        ),
        PositionedDirectional(top: MediaQuery.paddingOf(context).top + 10, start: 16, child: RoundButton(Icons.arrow_back_rounded, label: 'رجوع', shadow: true, onTap: () => Navigator.pop(context))),
        if (_party) const Positioned.fill(child: Confetti()),
      ]),
    );
  }

  static String _subtitle(Order o) => switch (o.stage) {
        Stage.placed when o.dueAt != null => 'مجدول ${day(o.dueAt!)}، ${clock(o.dueAt!)}',
        Stage.placed => 'ننتظر ${o.storeName} يأكد الطلب',
        Stage.cooking => '${o.storeName} دا يحضر أصنافك',
        Stage.ready when o.errand => 'أول سايق فارغ ياخذ الفزعة',
        Stage.ready => o.pickup ? 'مر على ${o.storeName} واستلمه' : 'السايق رايح ياخذه من المحل',
        Stage.out => 'خلي موبايلك يمك',
        Stage.delivered => 'نتمنى عجبك كل شي',
        Stage.cancelled => o.cancelReason ?? '',
      };
}

/// Minutes left, counting down by itself.
class _Eta extends StatelessWidget {
  const _Eta(this.at);
  final DateTime at;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final minutes = math.max(1, (at.difference(DateTime.now()).inSeconds / 60).ceil());
    return Container(
      width: 74,
      padding: const EdgeInsets.symmetric(vertical: 8),
      decoration: BoxDecoration(color: c.brand, borderRadius: BorderRadius.circular(20)),
      child: Column(children: [
        Rolling('$minutes', style: const TextStyle(color: Colors.white, fontSize: 26, height: 1.15, fontWeight: FontWeight.w700)),
        const Text('دقيقة', style: TextStyle(color: Colors.white, fontSize: 12)),
      ]),
    );
  }
}

/// The road of the order: finished parts are filled, the current one keeps moving.
class StageBar extends StatefulWidget {
  const StageBar(this.order, {super.key});
  final Order order;
  @override
  State<StageBar> createState() => _StageBarState();
}

class _StageBarState extends State<StageBar> with SingleTickerProviderStateMixin {
  late final _run = AnimationController(vsync: this, duration: const Duration(milliseconds: 1500));
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    context.still ? _run.stop() : _run.repeat();
  }

  @override
  void dispose() {
    _run.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final o = widget.order;
    final steps = [
      if (!o.errand) (Stage.placed, 'receipt', 'انبعث', o.placedAt),
      if (!o.errand) (Stage.cooking, 'chef', 'يتجهز', o.times['accepted']),
      (Stage.ready, o.errand ? 'search' : 'package', o.errand ? 'ندور سايق' : 'جاهز', o.errand ? o.placedAt : o.times['ready']),
      if (!o.pickup) (Stage.out, 'scooter', 'بالطريق', o.times['out']),
      (Stage.delivered, o.pickup ? 'bags' : 'house', o.pickup ? 'استلمته' : 'وصل', o.times['delivered']),
    ];
    final at = steps.indexWhere((s) => s.$1 == o.stage);
    return Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
      for (final (i, s) in steps.indexed)
        Expanded(
          child: Column(children: [
            AnimatedScale(
              scale: i == at ? 1.15 : 1,
              duration: const Duration(milliseconds: 420),
              curve: Curves.easeOutBack,
              child: AnimatedOpacity(opacity: i <= at ? 1 : .32, duration: const Duration(milliseconds: 400), child: i == at && o.active ? Floating(by: 4, child: Art(s.$2, size: 38)) : Art(s.$2, size: 38)),
            ),
            const SizedBox(height: 10),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 3),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(6),
                child: SizedBox(
                  height: 6,
                  child: Stack(fit: StackFit.expand, children: [
                    ColoredBox(color: c.sunken),
                    TweenAnimationBuilder(
                      tween: Tween(end: i < at || o.stage == Stage.delivered ? 1.0 : 0.0),
                      duration: const Duration(milliseconds: 600),
                      curve: Curves.easeOutCubic,
                      builder: (_, v, _) => FractionallySizedBox(alignment: AlignmentDirectional.centerStart, widthFactor: v, child: ColoredBox(color: c.brand)),
                    ),
                    if (i == at && o.active)
                      AnimatedBuilder(
                        animation: _run,
                        builder: (_, _) => context.still
                            ? FractionallySizedBox(alignment: AlignmentDirectional.centerStart, widthFactor: .5, child: ColoredBox(color: c.brand))
                            : Align(alignment: AlignmentDirectional(-2 + 4 * _run.value, 0), child: FractionallySizedBox(widthFactor: .5, child: DecoratedBox(decoration: BoxDecoration(color: c.brand, borderRadius: BorderRadius.circular(6))))),
                      ),
                  ]),
                ),
              ),
            ),
            const SizedBox(height: 7),
            Text(s.$3, style: TextStyle(fontSize: 12.5, fontWeight: i == at ? FontWeight.w700 : FontWeight.w500, color: i <= at ? c.ink : c.muted)),
            if (i <= at && s.$4 != null) Text(clock(s.$4!), style: TextStyle(fontSize: 11, color: c.muted)),
          ]),
        ),
    ]);
  }
}

/// The store, the door, and the scooter gliding between the places it reports.
class _RideMap extends StatefulWidget {
  const _RideMap({required this.order, required this.tiles});
  final Order order;
  final String tiles;
  @override
  State<_RideMap> createState() => _RideMapState();
}

class _RideMapState extends State<_RideMap> {
  final _map = MapController();
  bool _ready = false;

  CameraFit? get _fit {
    final o = widget.order;
    final all = [o.storeAt!, o.at!, ?o.driverAt];
    if (all.every((p) => p == all.first)) return null;
    return CameraFit.coordinates(coordinates: all, padding: EdgeInsets.fromLTRB(56, MediaQuery.paddingOf(context).top + 70, 56, 84), maxZoom: 16.5);
  }

  /// A driver who comes from elsewhere is brought into view.
  @override
  void didUpdateWidget(_RideMap old) {
    super.didUpdateWidget(old);
    final rider = widget.order.driverAt, fit = _fit;
    if (_ready && rider != null && fit != null && !_map.camera.visibleBounds.contains(rider)) {
      WidgetsBinding.instance.addPostFrameCallback((_) => mounted ? _map.fitCamera(fit) : null);
    }
  }

  @override
  void dispose() {
    _map.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final order = widget.order;
    final from = order.storeAt!, to = order.at!, rider = order.driverAt;
    return StreetMap(
      tiles: widget.tiles,
      controller: _map,
      onReady: () => _ready = true,
      center: LatLng((from.latitude + to.latitude) / 2, (from.longitude + to.longitude) / 2),
      fit: _fit,
      children: [
        PolylineLayer(polylines: [Polyline(points: _arc(from, to), color: c.brand.withValues(alpha: .65), strokeWidth: 4, pattern: StrokePattern.dashed(segments: const [9, 8]))]),
        MarkerLayer(markers: [artMarker(from, order.storeArt), artMarker(to, 'house', color: c.success)]),
        if (rider != null)
          TweenAnimationBuilder(
            tween: _PlaceTween(end: rider),
            duration: Duration(milliseconds: context.still ? 0 : 5200),
            builder: (_, at, _) => MarkerLayer(markers: [
              Marker(
                point: at,
                width: 66,
                height: 66,
                child: Pulse(
                  size: 54,
                  child: Center(
                    child: Container(
                      width: 54,
                      height: 54,
                      padding: const EdgeInsets.all(6),
                      decoration: BoxDecoration(color: c.gold, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 3), boxShadow: [BoxShadow(color: c.shadow, blurRadius: 12)]),
                      // The drawing faces left: turn it when the ride goes right.
                      child: Transform.flip(flipX: to.longitude > at.longitude, child: const Art('scooter', size: 36, color: Color(0xFF141B3D))),
                    ),
                  ),
                ),
              ),
            ]),
          ),
      ],
    );
  }

  /// A light bend, so it reads as "from here to there" and not as the streets to take.
  static List<LatLng> _arc(LatLng a, LatLng b) {
    final mid = LatLng((a.latitude + b.latitude) / 2 + (b.longitude - a.longitude).abs() * .22, (a.longitude + b.longitude) / 2);
    return [
      for (var i = 0; i <= 24; i++)
        () {
          final t = i / 24, s = 1 - t;
          return LatLng(s * s * a.latitude + 2 * s * t * mid.latitude + t * t * b.latitude, s * s * a.longitude + 2 * s * t * mid.longitude + t * t * b.longitude);
        }(),
    ];
  }
}

class _PlaceTween extends Tween<LatLng> {
  _PlaceTween({super.end});
  @override
  LatLng lerp(double t) => LatLng(begin!.latitude + (end!.latitude - begin!.latitude) * t, begin!.longitude + (end!.longitude - begin!.longitude) * t);
}

/// Without a map: the order's own little scene.
class _Scene extends StatelessWidget {
  const _Scene({required this.order});
  final Order order;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final art = switch (order.stage) {
      Stage.placed => 'receipt',
      Stage.cooking => 'chef',
      Stage.ready => order.pickup ? 'bags' : 'package',
      Stage.out => 'scooter',
      Stage.delivered => 'party',
      Stage.cancelled => 'receipt',
    };
    return Container(
      color: order.stage == Stage.cancelled ? c.sunken : c.brandSoft,
      alignment: Alignment.center,
      padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top, bottom: 18),
      child: AnimatedSwitcher(
        duration: const Duration(milliseconds: 450),
        switchInCurve: Curves.easeOutBack,
        transitionBuilder: (child, a) => ScaleTransition(scale: a, child: child),
        child: order.active ? Floating(key: ValueKey(art), by: 9, child: Art(art, size: 150)) : Art(art, key: ValueKey(art), size: 150),
      ),
    );
  }
}

class _Details extends StatelessWidget {
  const _Details(this.o);
  final Order o;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Panel(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text(o.storeName, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16))),
          Text(o.number, style: TextStyle(color: c.muted, fontSize: 13)),
        ]),
        const SizedBox(height: 8),
        if (o.errand) ...[
          Text(o.errandWhat ?? '', style: const TextStyle(fontWeight: FontWeight.w600)),
          if (o.errandFrom != null) Padding(padding: const EdgeInsets.only(top: 6), child: Fact(Icons.trip_origin_rounded, 'من ${o.errandFrom}')),
        ],
        for (final l in o.lines)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 5),
            child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Container(width: 30, height: 26, alignment: Alignment.center, decoration: BoxDecoration(color: c.sunken, borderRadius: BorderRadius.circular(9)), child: Text('${l.quantity}', style: const TextStyle(fontWeight: FontWeight.w700))),
              const SizedBox(width: 10),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(l.name, style: const TextStyle(fontWeight: FontWeight.w500)),
                  if (l.options.isNotEmpty) Text(l.options.map((e) => e.name).join('، '), style: TextStyle(color: c.muted, fontSize: 12.5)),
                  if (l.note != null) Text(l.note!, style: TextStyle(color: c.goldInk, fontSize: 12.5)),
                ]),
              ),
              Text(money(l.unitPrice * l.quantity)),
            ]),
          ),
        const Padding(padding: EdgeInsets.symmetric(vertical: 10), child: Divider()),
        if (o.discount > 0) _row('الخصم', '- ${money(o.discount)}'),
        if (!o.pickup) _row('التوصيل', o.fee == 0 ? 'مجاني' : money(o.fee)),
        _row('المجموع', money(o.total), strong: true),
        if (o.active) Text(o.pickup ? 'كاش بالمحل' : 'كاش للسايق', style: TextStyle(color: c.muted, fontSize: 13)),
        if (o.address != null) ...[
          const Padding(padding: EdgeInsets.symmetric(vertical: 10), child: Divider()),
          Row(children: [Icon(Icons.location_on_outlined, color: c.brand, size: 20), const SizedBox(width: 8), Expanded(child: Text(o.address!, style: const TextStyle(height: 1.5)))]),
        ],
        if (o.note != null) Padding(padding: const EdgeInsets.only(top: 8), child: Row(children: [Icon(Icons.edit_note_rounded, color: c.muted, size: 20), const SizedBox(width: 8), Expanded(child: Text(o.note!, style: TextStyle(color: c.muted)))])),
      ]),
    );
  }

  Widget _row(String a, String b, {bool strong = false}) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 2),
        child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text(a, style: TextStyle(fontWeight: strong ? FontWeight.w700 : FontWeight.w400)), Text(b, style: TextStyle(fontWeight: strong ? FontWeight.w700 : FontWeight.w500, fontSize: strong ? 17 : 15))]),
      );
}

class RatingCard extends StatefulWidget {
  const RatingCard({super.key, required this.order, required this.onDone});
  final Order order;
  final ValueChanged<Order> onDone;
  @override
  State<RatingCard> createState() => _RatingCardState();
}

class _RatingCardState extends State<RatingCard> {
  int _stars = 0, _driver = 0;
  final _comment = TextEditingController();
  bool _busy = false;
  @override
  void dispose() {
    _comment.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    setState(() => _busy = true);
    try {
      final o = await context.readShop.rate(widget.order.uuid, _stars, _driver == 0 ? null : _driver, _comment.text.trim());
      if (!mounted) return;
      widget.onDone(o);
      toast(context, 'وصل تقييمك، شكراً إلك');
    } on ApiError catch (e) {
      if (mounted) toast(context, e.message, bad: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    if (widget.order.stars != null) {
      return Panel(color: c.brandSoft, border: false, child: Row(children: [const Art('star', size: 36), const SizedBox(width: 10), Expanded(child: Text('قيمت هذا الطلب ${widget.order.stars} من 5', style: const TextStyle(fontWeight: FontWeight.w600)))]));
    }
    return Panel(
      child: AnimatedSize(
        duration: const Duration(milliseconds: 260),
        alignment: Alignment.topCenter,
        child: Column(children: [
          Text(widget.order.errand ? 'شلون كانت الفزعة؟' : 'شلون كان الأكل من ${widget.order.storeName}؟', textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
          StarPicker(value: _stars, onChanged: (v) => setState(() => _stars = v)),
          if (_stars > 0) ...[
            if (widget.order.driverName != null) ...[Text('والسايق ${widget.order.driverName}؟', style: const TextStyle(fontWeight: FontWeight.w600)), StarPicker(value: _driver, size: 34, onChanged: (v) => setState(() => _driver = v))],
            TextField(controller: _comment, maxLength: 500, minLines: 1, maxLines: 3, decoration: const InputDecoration(hintText: 'تحب تضيف شي؟', counterText: '')),
            const SizedBox(height: 12),
            MainButton('أرسل التقييم', busy: _busy, onTap: _send),
          ],
        ]),
      ),
    );
  }
}

class StarPicker extends StatelessWidget {
  const StarPicker({super.key, required this.value, required this.onChanged, this.size = 44});
  final int value;
  final ValueChanged<int> onChanged;
  final double size;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 10),
        child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
          for (var i = 1; i <= 5; i++)
            Pressable(
              label: '$i من 5',
              haptic: true,
              scale: .8,
              onTap: () => onChanged(i),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 3),
                child: AnimatedScale(scale: i <= value ? 1 : .86, duration: Duration(milliseconds: 180 + i * 50), curve: Curves.easeOutBack, child: Icon(i <= value ? Icons.star_rounded : Icons.star_outline_rounded, size: size, color: i <= value ? context.c.gold : context.c.muted)),
              ),
            ),
        ]),
      );
}

class ReorderButton extends StatefulWidget {
  const ReorderButton(this.order, {super.key, this.height = 50});
  final Order order;
  final double height;
  @override
  State<ReorderButton> createState() => _ReorderButtonState();
}

class _ReorderButtonState extends State<ReorderButton> {
  bool _busy = false;
  Future<void> _go() async {
    final shop = context.readShop;
    if (shop.pieces > 0 && !await confirm(context, 'نبدل السلة بهذا الطلب؟', text: 'الموجود بسلتك هسه ينمسح.', yes: 'بدلها')) return;
    setState(() => _busy = true);
    try {
      final missing = await shop.reorder(widget.order);
      if (!mounted) return;
      if (shop.lines.isEmpty) {
        toast(context, 'أصناف هذا الطلب مو موجودة هسه', bad: true);
      } else {
        if (missing > 0) toast(context, '${itemsCount(missing)} من الطلب ما موجود هسه، والباقي بالسلة', icon: Icons.info_outline_rounded);
        go(context, const CartPage());
      }
    } on ApiError catch (e) {
      if (mounted) toast(context, e.message, bad: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => QuietButton(_busy ? 'لحظة' : 'اطلبه مرة ثانية', height: widget.height, icon: Icons.replay_rounded, color: context.c.brand, onTap: _busy ? null : _go);
}
