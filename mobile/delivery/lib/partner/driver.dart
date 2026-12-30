import 'package:flutter/services.dart';
import 'package:geolocator/geolocator.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/brand.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/print/printer_page.dart';
import '../core/print/slips.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'app.dart';
import 'state.dart';

void _bad(BuildContext context, String m) => toast(context, m, bad: true);

class DriverHome extends StatefulWidget {
  const DriverHome({super.key});
  @override
  State<DriverHome> createState() => _DriverHomeState();
}

class _DriverHomeState extends State<DriverHome> {
  bool _busy = false;

  Future<void> _online(bool on) async {
    HapticFeedback.mediumImpact();
    setState(() => _busy = true);
    await attempt(context, () => context.readWork.setOnline(on), _bad);
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    final work = context.work;
    final c = context.c;
    final top = MediaQuery.paddingOf(context).top;
    return Scaffold(
      body: AnnotatedRegion(
        value: SystemUiOverlayStyle.light,
        child: Column(children: [
          ClipPath(
            clipper: const Sweep(),
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 420),
              color: work.online ? c.wall : const Color(0xFF2C3350),
              padding: EdgeInsets.fromLTRB(20, top + 14, 20, 28),
              child: Column(children: [
                Row(children: [
                  Expanded(
                    child: Pressable(
                      onTap: () => settings(context),
                      child: Row(children: [
                        const Art.light('scooter', size: 42),
                        const SizedBox(width: 10),
                        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(work.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w700)), Text(work.online ? 'بالدوام، تستقبل طلبات' : 'خارج الدوام', style: const TextStyle(color: Color(0xFFD5DDFF), fontSize: 13))])),
                      ]),
                    ),
                  ),
                  _Shift(on: work.online, busy: _busy, onChanged: _online),
                ]),
                const SizedBox(height: 18),
                Row(children: [
                  Figure('${work.stats['delivered'] ?? 0}', 'وصلتها اليوم'),
                  Figure(money(work.stats['cash'] ?? 0, unit: false), 'كاش بيدك'),
                  Figure(money(work.stats['fees'] ?? 0, unit: false), 'أجور التوصيل'),
                ]),
              ]),
            ),
          ),
          if (work.problem != null) Trouble(work.problem!.message, onTap: work.refresh),
          if (work.noPlace && (work.online || work.open.isNotEmpty)) const Trouble('الموقع مطفي: الزبون ما يشوفك على الخريطة. اضغط حتى تفتحه.', icon: Icons.location_off_rounded, onTap: Geolocator.openAppSettings),
          Expanded(
            child: RefreshIndicator(
              color: c.brand,
              onRefresh: work.refresh,
              child: !work.loaded && work.problem == null
                  ? Shimmer(child: ListView(padding: const EdgeInsets.all(20), children: [for (var i = 0; i < 3; i++) const Padding(padding: EdgeInsets.only(bottom: 14), child: Bone(height: 170, radius: 22))]))
                  : ListView(
                      padding: const EdgeInsets.fromLTRB(20, 8, 20, 40),
                      children: [
                        if (work.open.isNotEmpty) ...[
                          Heading('عندك ${count(work.open.length, 'توصيلة وحدة', 'توصيلتين', 'توصيلات', 'توصيلة')}', padding: const EdgeInsets.symmetric(vertical: 12)),
                          for (final (i, r) in work.open.indexed) Rise(key: ValueKey('o${r.uuid}'), index: i, child: _RunCard(r)),
                        ],
                        if (!work.online && work.open.isEmpty)
                          Padding(padding: const EdgeInsets.only(top: 40), child: Blank(art: 'moon', title: 'أنت خارج الدوام', text: 'ابدي الدوام حتى تطلعلك الطلبات القريبة.', action: 'ابدي الدوام', onAction: _busy ? null : () => _online(true)))
                        else if (work.online) ...[
                          Heading(work.pool.isEmpty ? 'طلبات متاحة' : 'طلبات متاحة، ${work.pool.length}', padding: const EdgeInsets.only(top: 14, bottom: 12)),
                          if (work.pool.isEmpty)
                            Padding(
                              padding: const EdgeInsets.symmetric(vertical: 26),
                              child: Column(children: [
                                Pulse(size: 96, child: const Art('bell', size: 84)),
                                const SizedBox(height: 18),
                                const Text('ننتظر طلب جاهز', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 17)),
                                Text('يرن الموبايل أول ما يطلع واحد.', style: TextStyle(color: c.muted)),
                              ]),
                            ),
                          for (final (i, r) in work.pool.indexed) Rise(key: ValueKey('p${r.uuid}'), index: i, child: _PoolCard(r)),
                        ],
                        if (work.done.isNotEmpty) ...[
                          const Heading('كملتها اليوم', padding: EdgeInsets.only(top: 18, bottom: 6)),
                          for (final r in work.done)
                            Padding(
                              padding: const EdgeInsets.symmetric(vertical: 9),
                              child: Row(children: [
                                Icon(Icons.check_circle_rounded, color: c.success, size: 22),
                                const SizedBox(width: 10),
                                Expanded(child: Text('${r.number}، ${r.customerName ?? ''}', maxLines: 1, overflow: TextOverflow.ellipsis)),
                                Text(clock(r.deliveredAt!), style: TextStyle(color: c.muted, fontSize: 13)),
                                const SizedBox(width: 12),
                                Text(money(r.toCollect), style: const TextStyle(fontWeight: FontWeight.w700)),
                              ]),
                            ),
                        ],
                      ],
                    ),
            ),
          ),
        ]),
      ),
    );
  }
}

/// The shift switch: wide enough to hit with a glove.
class _Shift extends StatelessWidget {
  const _Shift({required this.on, required this.busy, required this.onChanged});
  final bool on, busy;
  final ValueChanged<bool> onChanged;
  @override
  Widget build(BuildContext context) => Semantics(
        toggled: on,
        label: 'الدوام',
        child: GestureDetector(
          onTap: busy ? null : () => onChanged(!on),
          child: AnimatedContainer(
            duration: const Duration(milliseconds: 280),
            width: 92,
            height: 48,
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(color: on ? const Color(0xFF2F9A5F) : Colors.white24, borderRadius: BorderRadius.circular(48)),
            child: Stack(children: [
              Align(alignment: on ? AlignmentDirectional.centerStart : AlignmentDirectional.centerEnd, child: Padding(padding: const EdgeInsets.symmetric(horizontal: 9), child: Text(on ? 'شغال' : 'واقف', style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)))),
              AnimatedAlign(
                alignment: on ? AlignmentDirectional.centerEnd : AlignmentDirectional.centerStart,
                duration: const Duration(milliseconds: 280),
                curve: Curves.easeOutBack,
                child: Container(width: 40, height: 40, padding: const EdgeInsets.all(11), decoration: const BoxDecoration(color: Colors.white, shape: BoxShape.circle), child: busy ? const CircularProgressIndicator(strokeWidth: 2.4) : null),
              ),
            ]),
          ),
        ),
      );
}

/// From here, to there.
class _Way extends StatelessWidget {
  const _Way(this.run);
  final Run run;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    Widget stop(Color color, String title, String? text) => Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Container(width: 13, height: 13, margin: const EdgeInsets.only(top: 6), decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: color, width: 4))),
          const SizedBox(width: 11),
          Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(title, style: const TextStyle(fontWeight: FontWeight.w700)), if (text != null) Text(text, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.muted, fontSize: 13.5))])),
        ]);
    return Column(children: [
      stop(c.gold, run.pickupName ?? (run.errandWhat != null ? (run.errandBuy ? 'تشتري: ${run.errandWhat}' : 'فزعة: ${run.errandWhat}') : 'المحل'), run.pickupAddress),
      Align(alignment: AlignmentDirectional.centerStart, child: Container(width: 2, height: 15, margin: const EdgeInsetsDirectional.only(start: 5.5, top: 3, bottom: 1), color: c.line)),
      stop(c.success, run.customerName ?? 'الزبون', run.address),
    ]);
  }
}

String? _km(LatLng? a, LatLng? b) => a == null || b == null ? null : '${(const Haversine().distance(a, b) / 1000).toStringAsFixed(1)} كم';

class _PoolCard extends StatefulWidget {
  const _PoolCard(this.run);
  final Run run;
  @override
  State<_PoolCard> createState() => _PoolCardState();
}

class _PoolCardState extends State<_PoolCard> {
  bool _busy = false;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final r = widget.run;
    final km = _km(r.pickupAt, r.at);
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Panel(
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(children: [
            Expanded(child: Row(crossAxisAlignment: CrossAxisAlignment.baseline, textBaseline: TextBaseline.alphabetic, children: [Text(money(r.fee), style: TextStyle(fontSize: 21, fontWeight: FontWeight.w700, color: c.success)), const SizedBox(width: 6), Text('أجرة', style: TextStyle(color: c.muted, fontSize: 13))])),
            if (km != null) Tag(km, icon: Icons.route_rounded),
          ]),
          const SizedBox(height: 12),
          _Way(r),
          const SizedBox(height: 14),
          MainButton(
            'خذ الطلب',
            busy: _busy,
            onTap: () async {
              setState(() => _busy = true);
              final work = context.readWork;
              final nav = Navigator.of(context);
              final ok = await attempt(context, () => work.take(r), _bad);
              if (mounted) setState(() => _busy = false);
              if (ok) nav.push(MaterialPageRoute<void>(builder: (_) => RunPage(r.uuid)));
            },
          ),
        ]),
      ),
    );
  }
}

class _RunCard extends StatelessWidget {
  const _RunCard(this.run);
  final Run run;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Pressable(
        onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => RunPage(run.uuid))),
        child: Panel(
          color: c.brandSoft,
          border: false,
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Expanded(child: Text(run.number, style: const TextStyle(fontWeight: FontWeight.w700))),
              Text(run.toCollect == 0 ? 'مدفوع' : 'تاخذ ${money(run.toCollect)}', style: TextStyle(fontWeight: FontWeight.w700, color: c.brand)),
            ]),
            const SizedBox(height: 10),
            _Way(run),
            const SizedBox(height: 10),
            Align(alignment: AlignmentDirectional.centerEnd, child: Text('افتح التوصيلة', style: TextStyle(color: c.brand, fontWeight: FontWeight.w700))),
          ]),
        ),
      ),
    );
  }
}

/// One trip: both stops with call and directions, what is in the bag, the cash, and the slide at the end.
class RunPage extends StatelessWidget {
  const RunPage(this.uuid, {super.key});
  final String uuid;

  @override
  Widget build(BuildContext context) {
    final work = context.work;
    final c = context.c;
    final r = work.runs.where((r) => r.uuid == uuid).firstOrNull;
    if (r == null) return Scaffold(appBar: AppBar(), body: const Blank(art: 'package', title: 'هذه التوصيلة مو عندك'));
    final done = r.deliveredAt != null;
    return Scaffold(
      appBar: AppBar(title: Text('توصيلة ${r.number}'), actions: [IconButton(tooltip: 'اطبع الوصل', icon: const Icon(Icons.print_outlined), onPressed: () => printSlips(context, context.readWork.prefs, (_) => [runSlip(r)], restaurant: false))]),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 24), children: [
        Panel(
          color: r.toCollect == 0 ? c.success.withValues(alpha: .12) : c.brandSoft,
          border: false,
          child: Row(children: [
            const Art('money', size: 50),
            const SizedBox(width: 12),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(r.toCollect == 0 ? 'الطلب مدفوع' : money(r.toCollect), style: const TextStyle(fontSize: 24, height: 1.3, fontWeight: FontWeight.w700)), Text(r.toCollect == 0 ? 'لا تاخذ فلوس من الزبون' : 'تاخذها كاش من الزبون', style: TextStyle(color: c.muted))])),
          ]),
        ),
        const SizedBox(height: 14),
        _StopPanel(step: 1, color: c.gold, title: r.pickupName ?? (r.errandWhat != null ? (r.errandBuy ? 'مكان الشراء' : 'مكان الاستلام') : 'المحل'), text: r.pickupAddress, phone: r.pickupPhone, at: r.pickupAt),
        const SizedBox(height: 12),
        _StopPanel(step: 2, color: c.success, title: r.customerName ?? 'الزبون', text: r.address, phone: r.customerPhone, at: r.at),
        if (r.note != null) ...[const SizedBox(height: 12), Panel(child: Row(children: [Icon(Icons.edit_note_rounded, color: c.goldInk), const SizedBox(width: 10), Expanded(child: Text(r.note!, style: const TextStyle(fontWeight: FontWeight.w600)))]))],
        const SizedBox(height: 12),
        if (r.errandWhat != null)
          Panel(child: Row(children: [Art(r.errandBuy ? 'basket' : 'package', size: 38), const SizedBox(width: 12), Expanded(child: Text('${r.errandBuy ? 'اشتري' : 'وصل'}: ${r.errandWhat}', style: const TextStyle(fontWeight: FontWeight.w600)))]))
        else
          Panel(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('الطلب', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 6),
              for (final l in r.lines) Padding(padding: const EdgeInsets.symmetric(vertical: 4), child: Row(children: [SizedBox(width: 30, child: Text('${l.quantity}', style: TextStyle(fontWeight: FontWeight.w700, color: c.brand))), Expanded(child: Text(l.name))])),
            ]),
          ),
      ]),
      bottomNavigationBar: Container(
        color: c.surface,
        padding: EdgeInsets.fromLTRB(20, 12, 20, 14 + MediaQuery.paddingOf(context).bottom),
        child: done
            ? MainButton('توصلت ${clock(r.deliveredAt!)}', icon: Icons.check_rounded, color: c.successFill, onTap: () => Navigator.pop(context))
            : SlideToConfirm('اسحب من توصل الطلب', onDone: () async {
                final ok = await attempt(context, () => work.delivered(r), _bad);
                if (ok && context.mounted) {
                  toast(context, r.toCollect == 0 ? 'عاشت إيدك' : 'عاشت إيدك، صار عندك ${money(r.toCollect)} من هذا الطلب');
                  Navigator.pop(context);
                }
              }),
      ),
    );
  }
}

class _StopPanel extends StatelessWidget {
  const _StopPanel({required this.step, required this.color, required this.title, this.text, this.phone, this.at});
  final int step;
  final Color color;
  final String title;
  final String? text, phone;
  final LatLng? at;

  Future<void> _navigate(BuildContext context) async {
    final to = at != null ? '${at!.latitude},${at!.longitude}' : text ?? '';
    final ok = await launchUrl(Uri.https('www.google.com', '/maps/dir/', {'api': '1', 'destination': to, 'travelmode': 'driving'}), mode: LaunchMode.externalApplication).catchError((_) => false);
    if (!ok && context.mounted) toast(context, 'ما كدرنا نفتح الخرائط', bad: true);
  }

  @override
  Widget build(BuildContext context) => Panel(
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Container(width: 30, height: 30, alignment: Alignment.center, decoration: BoxDecoration(color: color, shape: BoxShape.circle), child: Text('$step', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700))),
            const SizedBox(width: 12),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 17)), if (text != null) Text(text!, style: TextStyle(color: context.c.muted, height: 1.5))])),
          ]),
          const SizedBox(height: 12),
          Row(children: [
            Expanded(child: QuietButton('الطريق', icon: Icons.navigation_rounded, color: context.c.brand, onTap: at == null && text == null ? null : () => _navigate(context))),
            if (phone != null) ...[const SizedBox(width: 10), Expanded(child: QuietButton('اتصال', icon: Icons.call_rounded, color: context.c.success, onTap: () => dial(context, phone!)))],
          ]),
        ]),
      );
}
