import 'dart:async';

import 'package:flutter/services.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

import '../core/format.dart';
import '../core/api.dart';
import '../core/brand.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'addresses.dart';
import 'auth.dart';
import 'cart.dart';
import 'home.dart';
import 'state.dart';
import 'tracking.dart';

/// Send anything from a place to a place, or have it bought.
class ErrandPage extends StatefulWidget {
  const ErrandPage({super.key, this.tab = false});

  /// Inside the shell: no back button.
  final bool tab;
  @override
  State<ErrandPage> createState() => _ErrandPageState();
}

class _Stop {
  final address = TextEditingController(), phone = TextEditingController();
  LatLng? at;
  Json toJson() => {'address': address.text.trim(), 'phone': latinDigits(phone.text).isEmpty ? null : latinDigits(phone.text), 'lat': at?.latitude, 'lng': at?.longitude};
  void dispose() {
    address.dispose();
    phone.dispose();
  }
}

class _ErrandPageState extends State<ErrandPage> {
  bool _buy = false, _busy = false, _filled = false;
  final _what = TextEditingController();
  final _from = _Stop(), _to = _Stop();
  int? _fee;
  double? _km;
  String? _problem, _whatError, _fromError, _toError;
  String _key = Shop.newKey();
  int _ask = 0;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final a = context.shop.address;
    if (!_filled && a != null && _to.address.text.isEmpty) {
      _filled = true;
      _to.address.text = a.full;
      _to.at = a.at;
      _to.phone.text = context.shop.phone;
    }
    if (_fee == null) _quote();
  }

  @override
  void dispose() {
    _what.dispose();
    _from.dispose();
    _to.dispose();
    super.dispose();
  }

  Future<void> _quote() async {
    final ask = ++_ask;
    try {
      final q = (await context.readShop.api.post('market/errands/quote', {'pickup': {'lat': _from.at?.latitude, 'lng': _from.at?.longitude}, 'dropoff': {'lat': _to.at?.latitude, 'lng': _to.at?.longitude}}))['quote'] as Json;
      if (!mounted || ask != _ask) return;
      setState(() {
        _fee = q['fee'] as int;
        _km = (q['distance_km'] as num?)?.toDouble();
        _problem = (q['problem'] as Json?)?['message'] as String?;
      });
    } on ApiError catch (e) {
      if (mounted && ask == _ask) setState(() => _problem = e.message);
    }
  }

  Future<void> _pin(_Stop stop, String title) async {
    final at = await go<LatLng>(context, MapPickerPage(start: stop.at, title: title));
    if (at == null) return;
    setState(() => stop.at = at);
    _quote();
  }

  Future<void> _send() async {
    setState(() {
      _whatError = _what.text.trim().isEmpty ? (_buy ? 'اكتب شنو نشتريلك' : 'اكتب شنو نوصل') : null;
      _fromError = _from.address.text.trim().isEmpty ? 'اكتب المكان' : null;
      _toError = _to.address.text.trim().isEmpty ? 'اكتب المكان' : null;
    });
    if (_whatError != null || _fromError != null || _toError != null) {
      HapticFeedback.mediumImpact();
      return;
    }
    if (!await needAccount(context) || !mounted) return;
    setState(() => _busy = true);
    try {
      final order = await context.readShop.sendErrand({'key': _key, 'type': _buy ? 'buy' : 'deliver', 'what': _what.text.trim(), 'pickup': _from.toJson(), 'dropoff': _to.toJson(), 'fee': _fee ?? 0});
      if (!mounted) return;
      setState(() {
        _key = Shop.newKey();
        _what.clear();
        _from.address.clear();
        _from.phone.clear();
        _from.at = null;
      });
      final page = MaterialPageRoute<void>(builder: (_) => TrackingPage(order: order, celebrate: true));
      widget.tab ? Navigator.push(context, page) : Navigator.pushReplacement(context, page);
    } on ApiError catch (e) {
      if (!mounted) return;
      toast(context, e.message, bad: true);
      if (e.status >= 400) _key = Shop.newKey(); // refused, so nothing was kept under the old one
      _quote();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Column(children: [
      Expanded(
        child: Material(
          color: c.bg,
          child: ListView(padding: EdgeInsets.zero, children: [
            ClipPath(
              clipper: const Sweep(),
              child: Container(
                color: c.wall,
                height: 176 + MediaQuery.paddingOf(context).top,
                padding: EdgeInsetsDirectional.fromSTEB(20, MediaQuery.paddingOf(context).top + 4, 6, 14),
                child: Row(children: [
                  Expanded(
                    child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.start, children: [
                      if (!widget.tab) RoundButton(Icons.arrow_back_rounded, label: 'رجوع', size: 38, background: Colors.white24, color: Colors.white, onTap: () => Navigator.pop(context)),
                      const Text('الفزعة', style: TextStyle(color: Colors.white, fontSize: 30, height: 1.35, fontWeight: FontWeight.w700)),
                      const Text('السايق ياخذ غرضك ويوصله، أو يشتريلك من أي مكان', style: TextStyle(color: Color(0xFFD5DDFF), height: 1.5)),
                    ]),
                  ),
                  _Rider(go: _busy),
                ]),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Segments(labels: const ['وصلي غرض', 'اشتريلي'], value: _buy ? 1 : 0, onChanged: (v) => setState(() => _buy = v == 1)),
                const SizedBox(height: 16),
                TextField(controller: _what, maxLength: 200, minLines: 1, maxLines: 3, decoration: InputDecoration(hintText: _buy ? 'شنو نشتريلك؟ مثلاً: كيلو تفاح وخبز' : 'شنو نوصل؟ مثلاً: كيس ملابس', counterText: '', errorText: _whatError, prefixIcon: Padding(padding: const EdgeInsets.all(9), child: Art(_buy ? 'basket' : 'package', size: 28)))),
                const SizedBox(height: 16),
                _StopCard(stop: _from, title: _buy ? 'منين نشتري' : 'منين ناخذه', color: c.gold, error: _fromError, onPin: () => _pin(_from, 'مكان الاستلام'), phoneHint: _buy ? 'رقم المحل إذا تعرفه' : 'رقم اللي يسلم الغرض'),
                Align(alignment: AlignmentDirectional.centerStart, child: Padding(padding: const EdgeInsetsDirectional.only(start: 26), child: Column(children: [for (var i = 0; i < 3; i++) Container(width: 4, height: 4, margin: const EdgeInsets.symmetric(vertical: 2.5), decoration: BoxDecoration(color: c.muted, shape: BoxShape.circle))]))),
                _StopCard(stop: _to, title: 'وين نوصله', color: c.success, error: _toError, onPin: () => _pin(_to, 'مكان التسليم'), phoneHint: 'رقم المستلم'),
                if (_buy) Padding(padding: const EdgeInsets.only(top: 14), child: Row(children: [Icon(Icons.info_outline_rounded, size: 19, color: c.muted), const SizedBox(width: 8), Expanded(child: Text('السايق يدفع سعر الغرض ويرجعله وية أجرة التوصيل من يوصل.', style: TextStyle(color: c.muted, fontSize: 13)))])),
              ]),
            ),
          ]),
        ),
      ),
      BottomBox(
        problem: _problem,
        child: Column(children: [
          Row(children: [
            Expanded(child: Text(_km == null ? 'أجرة الفزعة' : 'أجرة الفزعة، $_km كم', style: TextStyle(color: c.muted))),
            _fee == null ? const Shimmer(child: Bone(width: 80, height: 18)) : Money(_fee!, size: 19),
          ]),
          if (_from.at == null || _to.at == null) Align(alignment: AlignmentDirectional.centerStart, child: Text('حدد المكانين على الخريطة حتى يصير السعر دقيق', style: TextStyle(color: c.muted, fontSize: 12.5))),
          const SizedBox(height: 10),
          MainButton('اطلب فزعة', busy: _busy, onTap: _problem == null && _fee != null ? _send : null),
          if (widget.tab) SizedBox(height: 74 - MediaQuery.paddingOf(context).bottom.clamp(0, 34)),
        ]),
      ),
    ]);
  }
}

class _StopCard extends StatelessWidget {
  const _StopCard({required this.stop, required this.title, required this.color, required this.onPin, required this.phoneHint, this.error});
  final _Stop stop;
  final String title, phoneHint;
  final Color color;
  final VoidCallback onPin;
  final String? error;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Panel(
      padding: const EdgeInsets.all(14),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Container(width: 13, height: 13, margin: const EdgeInsetsDirectional.only(start: 8), decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: color, width: 4))),
          const SizedBox(width: 12),
          Expanded(child: Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16))),
          Pressable(onTap: onPin, child: Tag(stop.at == null ? 'على الخريطة' : 'تحدد المكان', icon: stop.at == null ? Icons.map_outlined : Icons.check_circle_rounded, color: stop.at == null ? c.brand : c.success)),
        ]),
        const SizedBox(height: 12),
        TextField(controller: stop.address, maxLength: 300, decoration: InputDecoration(hintText: 'المنطقة والشارع ونقطة دالة', counterText: '', errorText: error)),
        const SizedBox(height: 10),
        TextField(controller: stop.phone, keyboardType: TextInputType.phone, decoration: InputDecoration(hintText: phoneHint, prefixIcon: const Icon(Icons.phone_outlined, size: 20))),
      ]),
    );
  }
}

/// The scooter comes in, idles, and leaves when the errand is sent.
class _Rider extends StatelessWidget {
  const _Rider({required this.go});
  final bool go;
  @override
  Widget build(BuildContext context) => TweenAnimationBuilder(
        tween: Tween(begin: context.still ? 0.0 : 1.0, end: go ? -1.6 : 0.0),
        duration: const Duration(milliseconds: 900),
        curve: go ? Curves.easeInBack : Curves.easeOutCubic,
        builder: (_, v, child) => Transform.translate(offset: Offset(v * 200, 0), child: Transform.rotate(angle: v * .12, child: child)),
        child: const Floating(by: 3, child: Art.light('scooter', size: 120)),
      );
}
