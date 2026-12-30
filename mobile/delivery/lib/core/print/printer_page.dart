import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../theme.dart';
import '../widgets.dart';
import 'printer.dart';
import 'slip.dart';
import 'slips.dart';

/// Prints, and says what went wrong. The first time it asks which printer.
Future<void> printSlips(BuildContext context, SharedPreferences prefs, List<Slip> Function(Printer) slips, {bool restaurant = true}) async {
  if (!Printer(prefs).known) {
    final ok = await Navigator.push<bool>(context, MaterialPageRoute(builder: (_) => PrinterPage(prefs, first: true, restaurant: restaurant)));
    if (ok != true || !context.mounted) return;
  }
  final p = Printer(prefs);
  try {
    if (p.via.silent) toast(context, 'دا يطبع…');
    await p.print(slips(p));
  } on PrintProblem catch (e) {
    if (context.mounted) toast(context, e.message, bad: true);
  } catch (_) {
    if (context.mounted) toast(context, 'ما انطبع. جرب مرة ثانية، أو غير الطابعة من الإعدادات.', bad: true);
  }
}

/// A customer's receipt: no printer to remember, only the paper.
Future<void> printReceipt(BuildContext context, SharedPreferences prefs, Slip slip) async {
  final paper = await sheet<Paper>(
    context,
    (context) => Padding(
      padding: const EdgeInsets.fromLTRB(20, 10, 20, 24),
      child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        const Text('اطبع الوصل', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
        Text('تكدر تحفظه PDF من نفس النافذة.', style: TextStyle(color: context.c.muted)),
        const SizedBox(height: 14),
        for (final p in const [Paper.a4, Paper.roll80, Paper.roll58]) Padding(padding: const EdgeInsets.only(bottom: 10), child: QuietButton(p.roll ? 'طابعة وصولات، ${p.label}' : p.label, icon: p.roll ? Icons.receipt_long_rounded : Icons.print_rounded, height: 56, onTap: () => Navigator.pop(context, p))),
      ]),
    ),
  );
  if (paper == null || !context.mounted) return;
  try {
    await (Printer(prefs)
          ..via = Via.system
          ..paper = paper)
        .print([slip]);
  } catch (_) {
    if (context.mounted) toast(context, 'ما انفتحت نافذة الطباعة على هذا الجهاز.', bad: true);
  }
}

class PrinterPage extends StatefulWidget {
  const PrinterPage(this.prefs, {super.key, this.first = false, this.restaurant = true});
  final SharedPreferences prefs;

  /// Opened by a tap on "print": saving goes back to printing.
  final bool first;

  /// Drivers have no orders to accept, so no automatic copies.
  final bool restaurant;
  @override
  State<PrinterPage> createState() => _PrinterPageState();
}

class _PrinterPageState extends State<PrinterPage> {
  late final _p = Printer(widget.prefs);
  late final _address = TextEditingController(text: _p.via == Via.bluetooth ? '' : _p.address), _token = TextEditingController(text: _p.token);
  List<({String name, String address})>? _found;
  bool _looking = false, _testing = false;
  String? _problem;

  @override
  void dispose() {
    _address.dispose();
    _token.dispose();
    super.dispose();
  }

  static const _labels = {
    Via.system: ('طابعة عادية أو PDF', 'نافذة الطباعة مال الجهاز: ليزر، حبر، وأي طابعة معرفة عليه', Icons.print_rounded),
    Via.network: ('حرارية واي فاي', 'طابعة وصولات على شبكة المحل، تطبع مباشرة', Icons.wifi_rounded),
    Via.bluetooth: ('حرارية بلوتوث', 'الطابعة الصغيرة المتنقلة، تطبع مباشرة', Icons.bluetooth_rounded),
    Via.bridge: ('جسر الأجهزة', 'طابعة الكاشير على هذه الحاسبة، تطبع مباشرة', Icons.cable_rounded),
  };

  void _choose(Via via) => setState(() {
        if (via == _p.via) return;
        _p
          ..via = via
          ..address = via == Via.bridge ? 'http://127.0.0.1:9100' : ''
          ..name = '';
        if (via.silent && !_p.paper.roll) _p.paper = Paper.roll80;
        _address.text = _p.address;
        _problem = null;
      });

  Future<void> _look() async {
    setState(() {
      _looking = true;
      _problem = null;
    });
    try {
      final found = await Printer.nearby();
      if (mounted) setState(() => _found = found);
    } on PrintProblem catch (e) {
      if (mounted) setState(() => _problem = e.message);
    } catch (_) {
      if (mounted) setState(() => _problem = 'البلوتوث ما اشتغل على هذا الجهاز.');
    } finally {
      if (mounted) setState(() => _looking = false);
    }
  }

  bool _read() {
    if (_p.via == Via.network || _p.via == Via.bridge) _p.address = _address.text.trim();
    _p.token = _token.text.trim();
    final ok = switch (_p.via) {
      Via.system => true,
      Via.network => RegExp(r'^[\w.-]+(:\d{1,5})?$').hasMatch(_p.address),
      Via.bluetooth => _p.address.isNotEmpty,
      Via.bridge => RegExp(r'^https?://\S+$').hasMatch(_p.address),
    };
    setState(() => _problem = ok ? null : _p.via == Via.bluetooth ? 'اختار الطابعة من القائمة.' : 'اكتب عنوان الطابعة صحيح.');
    return ok;
  }

  Future<void> _test() async {
    FocusScope.of(context).unfocus();
    if (!_read()) return;
    setState(() => _testing = true);
    try {
      await _p.print([testSlip(_p.name.isEmpty ? _p.paper.label : _p.name)]);
    } on PrintProblem catch (e) {
      if (mounted) setState(() => _problem = e.message);
    } catch (_) {
      if (mounted) setState(() => _problem = 'ما انطبع. جرب مرة ثانية.');
    } finally {
      if (mounted) setState(() => _testing = false);
    }
  }

  Future<void> _save() async {
    if (!_read()) return;
    await _p.save();
    HapticFeedback.lightImpact();
    if (mounted) Navigator.pop(context, true);
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    Widget head(String t) => Padding(padding: const EdgeInsets.only(top: 22, bottom: 10), child: Text(t, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700)));
    Widget pick(bool on, VoidCallback onTap, Widget child) => Semantics(
          selected: on,
          child: Pressable(
            scale: .985,
            haptic: true,
            onTap: onTap,
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 180),
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(color: on ? c.brandSoft : c.surface, borderRadius: BorderRadius.circular(18), border: Border.all(color: on ? c.brand : c.line, width: on ? 2 : 1)),
              child: child,
            ),
          ),
        );
    return Scaffold(
      appBar: AppBar(title: const Text('الطابعة')),
      bottomNavigationBar: SafeArea(minimum: const EdgeInsets.fromLTRB(20, 8, 20, 16), child: MainButton(widget.first ? 'احفظ واطبع' : 'احفظ', onTap: _save)),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 4, 20, 24), children: [
        for (final v in Via.offered)
          Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: pick(
              _p.via == v,
              () => _choose(v),
              Row(children: [
                Icon(_labels[v]!.$3, color: c.brand, size: 28),
                const SizedBox(width: 14),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(_labels[v]!.$1, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)), Text(_labels[v]!.$2, style: TextStyle(color: c.muted, fontSize: 13, height: 1.5))])),
                if (_p.via == v) Icon(Icons.check_circle_rounded, color: c.brand),
              ]),
            ),
          ),
        if (_p.via == Via.network || _p.via == Via.bridge) ...[
          head(_p.via == Via.network ? 'عنوان الطابعة' : 'عنوان الجسر'),
          TextField(controller: _address, textDirection: TextDirection.ltr, keyboardType: TextInputType.url, autocorrect: false, decoration: InputDecoration(hintText: _p.via == Via.network ? '192.168.1.50' : 'http://127.0.0.1:9100', helperText: _p.via == Via.network ? 'تلكاه مطبوع إذا شغلت الطابعة وأنت ضاغط زر الورق' : null, helperMaxLines: 2)),
          if (_p.via == Via.bridge) Padding(padding: const EdgeInsets.only(top: 12), child: TextField(controller: _token, textDirection: TextDirection.ltr, autocorrect: false, decoration: const InputDecoration(labelText: 'رمز الجسر، إذا حاطين رمز'))),
        ],
        if (_p.via == Via.bluetooth) ...[
          head('الطابعة'),
          if (_p.address.isNotEmpty) Padding(padding: const EdgeInsets.only(bottom: 10), child: pick(true, () {}, Text(_p.name.isEmpty ? _p.address : _p.name, style: const TextStyle(fontWeight: FontWeight.w700)))),
          for (final b in _found ?? const <({String name, String address})>[])
            if (b.address != _p.address)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: pick(false, () => setState(() {
                      _p
                        ..address = b.address
                        ..name = b.name;
                    }), Text(b.name, style: const TextStyle(fontWeight: FontWeight.w600))),
              ),
          if (_found?.isEmpty == true) Padding(padding: const EdgeInsets.only(bottom: 10), child: Text(defaultTargetPlatform == TargetPlatform.iOS ? 'ما لكينا طابعة قريبة. الآيفون يشتغل بس ويا طابعات BLE.' : 'ما لكينا طابعة. اربطها أول من إعدادات البلوتوث بالموبايل، وارجع هنا.', style: TextStyle(color: c.muted, height: 1.6))),
          QuietButton(_looking ? 'دا يدور…' : 'دور على الطابعات', icon: Icons.bluetooth_searching_rounded, height: 54, onTap: _looking ? null : _look),
        ],
        head('الورق'),
        Row(children: [
          for (final (i, p) in [for (final p in Paper.values) if (p.roll || !_p.via.silent) p].indexed) ...[
            if (i > 0) const SizedBox(width: 8),
            Expanded(child: pick(_p.paper == p, () => setState(() => _p.paper = p), Center(child: Text(p.label, textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5))))),
          ],
        ]),
        if (widget.restaurant) ...[
          head('شنو ينطبع'),
          Panel(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
            child: Column(children: [
              for (final (label, value, set) in [
                ('نسخة المطبخ، خط كبير بدون أسعار', _p.kitchen, (bool v) => _p.kitchen = v),
                ('وصل الزبون بالأسعار والعنوان', _p.bill, (bool v) => _p.bill = v),
                if (_p.via.silent) ('اطبع وحدك أول ما أقبل الطلب', _p.auto, (bool v) => _p.auto = v),
              ])
                Row(children: [Expanded(child: Padding(padding: const EdgeInsets.symmetric(vertical: 10), child: Text(label, style: const TextStyle(fontWeight: FontWeight.w600)))), Switch(value: value, onChanged: (v) => setState(() => set(v)))]),
            ]),
          ),
        ],
        if (_problem != null) Padding(padding: const EdgeInsets.only(top: 16), child: Text(_problem!, style: TextStyle(color: c.danger, fontWeight: FontWeight.w600, height: 1.6))),
        const SizedBox(height: 18),
        QuietButton(_testing ? 'دا يطبع…' : 'اطبع ورقة تجربة', icon: Icons.receipt_long_rounded, height: 54, onTap: _testing ? null : _test),
      ]),
    );
  }
}
