import 'dart:async';

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:wakelock_plus/wakelock_plus.dart';

import '../core/api.dart';
import '../core/brand.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/print/printer.dart';
import '../core/print/printer_page.dart';
import '../core/print/slip.dart';
import '../core/print/slips.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'app.dart';
import 'seller.dart';
import 'state.dart';

void _bad(BuildContext context, String m) => toast(context, m, bad: true);

class RestaurantHome extends StatefulWidget {
  const RestaurantHome({super.key});
  @override
  State<RestaurantHome> createState() => _RestaurantHomeState();
}

class _RestaurantHomeState extends State<RestaurantHome> {
  int _tab = 0;
  int? _store;
  Timer? _minute;

  @override
  void initState() {
    super.initState();
    WakelockPlus.enable().catchError((_) {}); // it lies on the counter: the screen stays on
    _minute = Timer.periodic(const Duration(seconds: 30), (_) => mounted ? setState(() {}) : null);
  }

  @override
  void dispose() {
    _minute?.cancel();
    WakelockPlus.disable().catchError((_) {});
    super.dispose();
  }

  static bool _in(int tab, Order o) => switch (o.stage) { Stage.placed => tab == 0, Stage.cooking => tab == 1, Stage.ready || Stage.out => tab == 2, _ => tab == 3 };

  @override
  Widget build(BuildContext context) {
    final work = context.work;
    final c = context.c;
    final mine = [for (final o in work.orders) if (_store == null || o.storeId == _store) o];
    final list = [for (final o in mine) if (_in(_tab, o)) o];
    if (_tab < 2) list.sort((a, b) => (a.dueAt ?? a.placedAt).compareTo(b.dueAt ?? b.placedAt)); // the longest waiting first
    final one = work.stores.length == 1 ? work.stores.first : work.stores.where((s) => s.id == _store).firstOrNull;
    return Scaffold(
      body: AnnotatedRegion(
        value: SystemUiOverlayStyle.light,
        child: Column(children: [
          ClipPath(
            clipper: const Sweep(),
            child: Container(
              color: c.wall,
              padding: EdgeInsets.fromLTRB(20, MediaQuery.paddingOf(context).top + 14, 20, 28),
              child: Column(children: [
                Row(children: [
                  Expanded(
                    child: Pressable(
                      onTap: () => settings(context),
                      child: Row(children: [
                        Art.light(one?.art ?? 'store', size: 40),
                        const SizedBox(width: 10),
                        Expanded(child: Text(one?.name ?? (work.stores.isEmpty ? work.name : 'كل المحلات'), maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w700))),
                      ]),
                    ),
                  ),
                  if (one != null) ...[
                    if (!one.partner) ...[
                      RoundButton(Icons.restaurant_menu_rounded, label: 'الأصناف', background: Colors.white24, color: Colors.white, onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => MenuPage(one)))),
                      const SizedBox(width: 8),
                    ],
                    if (one.active)
                      Pressable(
                      onTap: () => _busyFor(one),
                      child: Container(
                        height: 44,
                        padding: const EdgeInsets.symmetric(horizontal: 14),
                        decoration: BoxDecoration(color: one.open ? const Color(0xFF2F9A5F) : c.gold, borderRadius: BorderRadius.circular(44)),
                        child: Row(children: [Icon(one.open ? Icons.check_circle_rounded : Icons.pause_circle_filled_rounded, color: one.open ? Colors.white : const Color(0xFF11183A), size: 19), const SizedBox(width: 6), Text(one.open ? 'يستقبل' : one.paused ? 'مشغول' : 'مغلق', style: TextStyle(color: one.open ? Colors.white : const Color(0xFF11183A), fontWeight: FontWeight.w700))]),
                      ),
                    ),
                  ],
                ]),
                const SizedBox(height: 16),
                Row(children: [
                  Figure('${work.stats['orders'] ?? 0}', 'طلبات اليوم'),
                  Figure('${work.stats['delivered'] ?? 0}', 'توصلت'),
                  Figure(money(work.stats['sales'] ?? 0, unit: false), 'مبيعات'),
                ]),
              ]),
            ),
          ),
          if (work.problem != null) Trouble(work.problem!.message, onTap: work.refresh),
          if (one != null && one.partner) Padding(padding: const EdgeInsets.fromLTRB(16, 10, 16, 0), child: _MyStore(one)),
          if (work.stores.length > 1)
            SizedBox(
              height: 54,
              child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.fromLTRB(16, 12, 16, 0), children: [
                for (final (id, name) in [(null, 'الكل'), for (final s in work.stores) (s.id, s.name)])
                  Padding(padding: const EdgeInsetsDirectional.only(end: 8), child: QuietButton(name, height: 42, color: _store == id ? c.brand : null, onTap: () => setState(() => _store = id))),
              ]),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 4),
            child: Row(children: [
              for (final (i, label) in const ['جديدة', 'تتجهز', 'جاهزة', 'خلصت'].indexed)
                Expanded(child: _Tab(label, count: i == 3 ? null : mine.where((o) => _in(i, o)).length, on: i == _tab, alert: i == 0, onTap: () => setState(() => _tab = i))),
            ]),
          ),
          Expanded(
            child: RefreshIndicator(
              color: c.brand,
              onRefresh: work.refresh,
              child: !work.loaded && work.problem == null
                  ? Shimmer(child: ListView(padding: const EdgeInsets.all(20), children: [for (var i = 0; i < 3; i++) const Padding(padding: EdgeInsets.only(bottom: 14), child: Bone(height: 190, radius: 22))]))
                  : list.isEmpty
                      ? LayoutBuilder(
                          builder: (_, box) => ListView(children: [
                            SizedBox(
                              height: box.maxHeight,
                              child: work.stores.isEmpty && work.loaded
                                  ? const Blank(art: 'store', title: 'ما مربوط بحسابك محل', text: 'خلي مدير النظام يربطك من شاشة التوصيل.')
                                  : Blank(art: const ['bell', 'chef', 'package', 'receipt'][_tab], title: one?.active == false ? 'محلك بعده ما مفتوح' : const ['ماكو طلب جديد', 'المطبخ فارغ', 'ماكو طلب ينتظر', 'بعده ما خلص طلب اليوم'][_tab], text: one?.active == false ? 'جهز قائمتك واطلب الافتتاح، والطلبات توصلك هنا.' : _tab == 0 ? 'يرن الجهاز أول ما يوصل طلب.' : null),
                            ),
                          ]),
                        )
                      : ListView.builder(padding: const EdgeInsets.fromLTRB(16, 8, 16, 40), itemCount: list.length, itemBuilder: (_, i) => Rise(key: ValueKey(list[i].uuid + list[i].stage.name), index: i, child: OrderTicket(list[i], showStore: work.stores.length > 1))),
            ),
          ),
        ]),
      ),
    );
  }

  Future<void> _busyFor(Store s) async {
    final minutes = await sheet<int>(
      context,
      (context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 10, 20, 24),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text(s.paused ? 'المحل موقف هسه' : 'توقف استقبال الطلبات؟', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
          Text(s.paused ? 'يرجع يستقبل وحده ${s.opensAt == null ? '' : clockOf(s.opensAt!)}' : 'يرجع يستقبل وحده بعد الوقت اللي تختاره.', style: TextStyle(color: context.c.muted)),
          const SizedBox(height: 16),
          if (s.paused)
            MainButton('ارجع استقبل هسه', color: context.c.successFill, onTap: () => Navigator.pop(context, 0))
          else
            Wrap(spacing: 10, runSpacing: 10, children: [
              for (final (m, l) in const [(15, 'ربع ساعة'), (30, 'نص ساعة'), (60, 'ساعة'), (120, 'ساعتين')]) SizedBox(width: (MediaQuery.sizeOf(context).width - 50) / 2, child: QuietButton(l, height: 56, onTap: () => Navigator.pop(context, m))),
            ]),
        ]),
      ),
    );
    if (minutes != null && mounted) await attempt(context, () => context.readWork.pause(s, minutes), _bad);
  }
}

/// The way to a seller's own menu, and what is happening with it.
class _MyStore extends StatelessWidget {
  const _MyStore(this.store);
  final Store store;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final (text, ink) = !store.active
        ? store.openRequested
            ? ('الإدارة دا تراجع محلك', c.goldInk)
            : ('كمل قائمتك واطلب الافتتاح', c.brand)
        : store.rejected > 0
            ? ('${itemsCount(store.rejected)} يحتاج تعديل', c.danger)
            : store.pending > 0
                ? ('تعديلات تنتظر الموافقة: ${store.pending}', c.goldInk)
                : ('الأصناف والأسعار والدوام والمستحقات', c.muted);
    return Pressable(
      haptic: true,
      onTap: () async {
        await Navigator.push(context, MaterialPageRoute<void>(builder: (_) => SellerPage(store.id)));
        if (context.mounted) await context.readWork.refresh();
      },
      child: Panel(
        child: Row(children: [
          const Art('plate', size: 40),
          const SizedBox(width: 12),
          Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [const Text('قائمتي', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700)), Text(text, style: TextStyle(color: ink, fontSize: 13.5, fontWeight: FontWeight.w600))])),
          Icon(Icons.chevron_right_rounded, color: c.muted),
        ]),
      ),
    );
  }
}

class _Tab extends StatelessWidget {
  const _Tab(this.label, {required this.count, required this.on, required this.onTap, this.alert = false});
  final String label;
  final int? count;
  final bool on, alert;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final hot = alert && (count ?? 0) > 0;
    return Pressable(
      onTap: onTap,
      haptic: true,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        height: 48,
        margin: const EdgeInsets.symmetric(horizontal: 3),
        alignment: Alignment.center,
        decoration: BoxDecoration(color: on ? c.brand : c.surface, borderRadius: BorderRadius.circular(16), border: Border.all(color: on ? c.brand : c.line)),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          Flexible(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14, color: on ? Colors.white : c.ink))),
          if ((count ?? 0) > 0) ...[
            const SizedBox(width: 5),
            Pulse(
              on: hot && !on,
              size: 20,
              child: Container(constraints: const BoxConstraints(minWidth: 20), height: 20, alignment: Alignment.center, padding: const EdgeInsets.symmetric(horizontal: 5), decoration: BoxDecoration(color: on ? Colors.white : hot ? c.brand : c.sunken, borderRadius: BorderRadius.circular(20)), child: Rolling('$count', style: TextStyle(fontSize: 12, height: 1.2, fontWeight: FontWeight.w700, color: on ? c.brand : hot ? Colors.white : c.ink))),
            ),
          ],
        ]),
      ),
    );
  }
}

/// An order the way a kitchen reads it: what and how many first, then who.
class OrderTicket extends StatefulWidget {
  const OrderTicket(this.order, {super.key, this.showStore = false});
  final Order order;
  final bool showStore;
  @override
  State<OrderTicket> createState() => _OrderTicketState();
}

class _OrderTicketState extends State<OrderTicket> {
  bool _busy = false;

  List<Slip> _slips(Printer p) => [if (p.kitchen || !p.bill) orderSlip(widget.order, kitchen: true), if (p.bill) orderSlip(widget.order)];

  Future<bool> _do(String action, [Json body = const {}]) async {
    HapticFeedback.mediumImpact();
    setState(() => _busy = true);
    final ok = await attempt(context, () => context.readWork.move(widget.order, action, body), _bad);
    if (mounted) setState(() => _busy = false);
    return ok;
  }

  Future<void> _accept() async {
    final minutes = await sheet<int>(
      context,
      (context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 10, 20, 24),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Text('شكد يريد وقت؟', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
          Text('الزبون يشوف وقت الوصول من هنا.', style: TextStyle(color: context.c.muted)),
          const SizedBox(height: 16),
          Wrap(spacing: 10, runSpacing: 10, children: [
            for (final m in const [10, 15, 20, 30, 45, 60])
              Pressable(
                haptic: true,
                onTap: () => Navigator.pop(context, m),
                child: Container(
                  width: (MediaQuery.sizeOf(context).width - 60) / 3,
                  padding: const EdgeInsets.symmetric(vertical: 13),
                  decoration: BoxDecoration(color: context.c.brandSoft, borderRadius: BorderRadius.circular(18)),
                  child: Column(children: [Text('$m', style: TextStyle(fontSize: 25, height: 1.2, fontWeight: FontWeight.w700, color: context.c.brand)), const Text('دقيقة')]),
                ),
              ),
          ]),
        ]),
      ),
    );
    if (minutes == null || !mounted) return;
    final prefs = context.readWork.prefs, page = Navigator.of(context).context; // the ticket moves to the next tab
    final slips = _slips;
    if (!await _do('accept', {'minutes': minutes})) return;
    final p = Printer(prefs);
    if (p.auto && p.via.silent && page.mounted) await printSlips(page, prefs, slips);
  }

  Future<void> _refuse() async {
    final why = await sheet<String>(
      context,
      (context) => ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(20, 10, 20, 24), children: [
        const Text('ليش ترفض الطلب؟', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
        Text('الزبون يشوف السبب.', style: TextStyle(color: context.c.muted)),
        const SizedBox(height: 6),
        for (final w in const ['صنف من الطلب خلص', 'المطبخ مزحوم', 'المحل دا يغلق', 'ما كدرنا نتصل بالزبون']) ListTile(contentPadding: EdgeInsets.zero, title: Text(w), trailing: const Icon(Icons.chevron_right_rounded), onTap: () => Navigator.pop(context, w)),
        const SizedBox(height: 8),
        MainButton('رجوع', onTap: () => Navigator.pop(context)),
      ]),
    );
    if (why != null) await _do('cancel', {'reason': why});
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final o = widget.order;
    final waited = DateTime.now().difference(o.placedAt).inMinutes;
    final late = o.stage == Stage.placed && waited >= 5 && o.dueAt == null;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Panel(
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(children: [
            Expanded(child: Text(o.number, style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w700))),
            if (o.dueAt != null)
              Tag('${day(o.dueAt!)} ${clock(o.dueAt!)}', icon: Icons.event_rounded, color: c.goldInk)
            else if (o.active)
              Tag(waited < 1 ? 'هسه' : 'قبل ${minutesCount(waited)}', icon: Icons.schedule_rounded, color: late ? c.danger : null, solid: late)
            else
              Tag(o.short, color: o.stage == Stage.cancelled ? c.danger : c.success),
          ]),
          if (widget.showStore) Text(o.storeName, style: TextStyle(color: c.muted)),
          const SizedBox(height: 6),
          Row(children: [
            Tag(o.pickup ? 'يستلمه الزبون' : 'توصيل', icon: o.pickup ? Icons.shopping_bag_outlined : Icons.delivery_dining_rounded, color: o.pickup ? c.goldInk : c.brand),
            if (o.stage == Stage.out) ...[const SizedBox(width: 8), Tag('ويا السايق', color: c.success)],
          ]),
          const SizedBox(height: 10),
          for (final l in o.lines)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 5),
              child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Container(width: 34, height: 30, alignment: Alignment.center, decoration: BoxDecoration(color: l.quantity > 1 ? c.brand : c.sunken, borderRadius: BorderRadius.circular(10)), child: Text('${l.quantity}', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16, color: l.quantity > 1 ? Colors.white : c.ink))),
                const SizedBox(width: 11),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(l.name, style: const TextStyle(fontSize: 16.5, fontWeight: FontWeight.w600)),
                    if (l.options.isNotEmpty) Text(l.options.map((e) => e.name).join('، '), style: TextStyle(color: c.muted)),
                    if (l.note != null) Text(l.note!, style: TextStyle(color: c.danger, fontWeight: FontWeight.w600)),
                  ]),
                ),
              ]),
            ),
          if (o.note != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text('ملاحظة: ${o.note}', style: TextStyle(color: c.danger, fontWeight: FontWeight.w600))),
          if (o.cancelReason != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text(o.cancelReason!, style: TextStyle(color: c.muted))),
          const Padding(padding: EdgeInsets.symmetric(vertical: 11), child: Divider()),
          Row(children: [
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(o.customerName ?? 'زبون', style: const TextStyle(fontWeight: FontWeight.w600)), Text(money(o.subtotal), style: TextStyle(color: c.muted))])),
            RoundButton(Icons.print_outlined, label: 'اطبع الطلب', background: c.sunken, onTap: () => printSlips(context, context.readWork.prefs, _slips)),
            const SizedBox(width: 8),
            if (o.customerPhone != null && o.active) RoundButton(Icons.call_rounded, label: 'اتصل بالزبون', background: c.sunken, color: c.success, onTap: () => dial(context, o.customerPhone!)),
          ]),
          if (o.stage == Stage.placed) ...[
            const SizedBox(height: 12),
            Row(children: [
              QuietButton('رفض', height: 56, color: c.danger, onTap: _busy ? null : _refuse),
              const SizedBox(width: 10),
              Expanded(child: MainButton('اقبل الطلب', busy: _busy, onTap: _accept)),
            ]),
          ] else if (o.stage == Stage.cooking) ...[
            const SizedBox(height: 12),
            MainButton('صار جاهز', icon: Icons.check_rounded, color: c.successFill, busy: _busy, onTap: () => _do('ready')),
          ] else if (o.stage == Stage.ready && o.pickup) ...[
            const SizedBox(height: 12),
            MainButton('استلمه الزبون', busy: _busy, onTap: () => _do('delivered')),
          ] else if (o.stage == Stage.ready)
            Padding(padding: const EdgeInsets.only(top: 12), child: Row(children: [Pulse(size: 20, color: c.gold, child: Icon(Icons.delivery_dining_rounded, color: c.goldInk)), const SizedBox(width: 10), Text('ننتظر السايق ياخذه', style: TextStyle(color: c.muted))])),
        ]),
      ),
    );
  }
}

/// Sold out and back again: the same switch as the cashier's.
class MenuPage extends StatefulWidget {
  const MenuPage(this.store, {super.key});
  final Store store;
  @override
  State<MenuPage> createState() => _MenuPageState();
}

class _MenuPageState extends State<MenuPage> {
  List<MenuSection>? _sections;
  ApiError? _error;
  String _q = '';
  final _on = <int, bool>{};

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final s = await context.readWork.menu(widget.store.id);
      if (mounted) setState(() => _sections = s);
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Future<void> _set(Item i, bool on) async {
    HapticFeedback.selectionClick();
    final before = _on[i.id];
    setState(() => _on[i.id] = on);
    final ok = await attempt(context, () => context.readWork.setAvailable(widget.store.id, i.id, on), _bad);
    if (!mounted) return;
    ok ? toast(context, on ? '${i.name} رجع للقائمة' : '${i.name} انكتب عليه خلص') : setState(() => before == null ? _on.remove(i.id) : _on[i.id] = before);
  }

  @override
  Widget build(BuildContext context) {
    final sections = _sections;
    return Scaffold(
      appBar: AppBar(title: Text('أصناف ${widget.store.name}')),
      body: _error != null
          ? Blank(art: 'plate', title: 'ما انفتحت القائمة', text: _error!.message, action: 'حاول مرة ثانية', onAction: _load)
          : sections == null
              ? Shimmer(child: ListView(padding: const EdgeInsets.all(20), children: [for (var i = 0; i < 8; i++) const Padding(padding: EdgeInsets.only(bottom: 14), child: Bone(height: 62))]))
              : ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 40), children: [
                  TextField(onChanged: (v) => setState(() => _q = v.trim()), decoration: const InputDecoration(hintText: 'دور على صنف', prefixIcon: Icon(Icons.search_rounded))),
                  for (final s in sections)
                    if (s.items.any((i) => i.name.contains(_q))) ...[
                      Heading(s.name, padding: const EdgeInsets.only(top: 20, bottom: 4)),
                      for (final i in s.items)
                        if (i.name.contains(_q))
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 7),
                            child: AnimatedOpacity(
                              duration: const Duration(milliseconds: 200),
                              opacity: _on[i.id] ?? i.available ? 1 : .55,
                              child: Row(children: [
                                SizedBox.square(dimension: 52, child: Photo(url: i.image, art: i.art, artSize: 38, radius: 14)),
                                const SizedBox(width: 12),
                                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(i.name, style: const TextStyle(fontWeight: FontWeight.w600)), Text(_on[i.id] ?? i.available ? money(i.price) : 'خلص', style: TextStyle(color: context.c.muted, fontSize: 13))])),
                                Switch(value: _on[i.id] ?? i.available, onChanged: (v) => _set(i, v)),
                              ]),
                            ),
                          ),
                    ],
                ]),
    );
  }
}
