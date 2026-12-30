import 'package:material_ui/material_ui.dart';

import '../core/config.dart';
import '../core/format.dart';
import '../core/api.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'auth.dart';
import 'services.dart';
import 'state.dart';

/// "انضم معنا": drivers and shops ask to work with the shop.
class JoinPage extends StatefulWidget {
  const JoinPage({super.key});
  @override
  State<JoinPage> createState() => _JoinPageState();
}

class _JoinPageState extends State<JoinPage> {
  static const _vehicles = {'motorcycle': 'ماطور', 'car': 'سيارة', 'tuktuk': 'ستوتة', 'bicycle': 'بايسكل'};
  final _name = TextEditingController(), _phone = TextEditingController(), _city = TextEditingController(text: 'كركوك'), _age = TextEditingController(), _business = TextEditingController(), _note = TextEditingController();
  bool _driver = true, _experienced = false, _busy = false;
  String? _vehicle, _kind, _wrong, _problem;
  List<Json> _sent = [];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    for (final t in [_name, _phone, _city, _age, _business, _note]) {
      t.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    final shop = context.readShop;
    if (!shop.signedIn) return;
    if (_name.text.isEmpty) _name.text = shop.name;
    if (_phone.text.isEmpty) _phone.text = shop.phone;
    try {
      final sent = (await shop.api.get('market/applications'))['applications'] as List;
      if (mounted) setState(() => _sent = sent.cast<Json>());
    } on ApiError {
      // The form works without the list.
    }
  }

  Future<void> _send() async {
    if (!await needAccount(context) || !mounted) return;
    setState(() {
      _busy = true;
      _wrong = _problem = null;
    });
    try {
      await context.readShop.api.post('market/applications', {
        'kind': _driver ? 'driver' : 'store', 'name': _name.text.trim(), 'phone': latinDigits(_phone.text), 'city': _city.text.trim(), 'note': _note.text.trim().isEmpty ? null : _note.text.trim(),
        if (_driver) ...{'age': int.tryParse(latinDigits(_age.text)), 'vehicle': _vehicle, 'experienced': _experienced} else ...{'business': _business.text.trim(), 'business_kind': _kind},
      });
      if (!mounted) return;
      _note.clear();
      await _load();
      if (!mounted) return;
      await sheet<void>(
        context,
        (context) => Padding(
          padding: const EdgeInsets.fromLTRB(24, 12, 24, 28),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Floating(child: Container(width: 120, height: 120, alignment: Alignment.center, decoration: BoxDecoration(color: context.c.brandSoft, shape: BoxShape.circle), child: const Art('join', size: 74))),
            const SizedBox(height: 14),
            const Text('وصلنا طلبك', style: TextStyle(fontSize: 21, fontWeight: FontWeight.w700)),
            const SizedBox(height: 6),
            Text('نتصل بيك على رقمك، وتشوف حالة الطلب بهذه الصفحة.', textAlign: TextAlign.center, style: TextStyle(color: context.c.muted, height: 1.6)),
            const SizedBox(height: 20),
            MainButton('تمام', onTap: () => Navigator.pop(context)),
          ]),
        ),
      );
    } on ApiError catch (e) {
      if (mounted) {
        setState(() {
          _wrong = e.reason;
          _problem = e.message;
        });
        toast(context, e.message, bad: true);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String? _err(String key) => _wrong == key ? _problem : null;

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Scaffold(
      appBar: AppBar(title: const Text('انضم معنا')),
      bottomNavigationBar: Container(
        padding: EdgeInsets.fromLTRB(20, 12, 20, 14 + MediaQuery.paddingOf(context).bottom + MediaQuery.viewInsetsOf(context).bottom),
        decoration: BoxDecoration(color: c.surface, border: Border(top: BorderSide(color: c.line))),
        child: MainButton('أرسل الطلب', busy: _busy, onTap: _send),
      ),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 4, 20, 24), children: [
        for (final a in _sent) Padding(padding: const EdgeInsets.only(bottom: 10), child: _Sent(a)),
        Row(children: [
          Expanded(child: _Side(art: 'scooter', title: 'سايق', text: 'وصل طلبات بوقتك', on: _driver, onTap: () => setState(() => _driver = true))),
          const SizedBox(width: 12),
          Expanded(child: _Side(art: 'store', title: 'مطعم أو محل', text: 'بيع من التطبيق', on: !_driver, onTap: () => setState(() => _driver = false))),
        ]),
        const SizedBox(height: 20),
        if (!_driver) ...[
          Labelled('اسم المحل', child: TextField(controller: _business, maxLength: 80, decoration: InputDecoration(counterText: '', errorText: _err('business')))),
          Labelled('نوع المحل', child: PickField(title: 'اختار نوع المحل', options: {for (final k in storeKinds.entries) k.key: k.value.$1}, value: _kind, error: _err('business_kind'), onChanged: (v) => setState(() => _kind = v))),
        ],
        Labelled(_driver ? 'الاسم الكامل' : 'اسم صاحب المحل', child: TextField(controller: _name, maxLength: 80, decoration: InputDecoration(counterText: '', errorText: _err('name')))),
        Labelled('رقم الهاتف', child: TextField(controller: _phone, keyboardType: TextInputType.phone, textDirection: TextDirection.ltr, decoration: InputDecoration(errorText: _err('phone')))),
        Labelled('المدينة والمنطقة', child: TextField(controller: _city, maxLength: 60, decoration: InputDecoration(counterText: '', errorText: _err('city')))),
        if (_driver) ...[
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Labelled('العمر', child: TextField(controller: _age, keyboardType: TextInputType.number, maxLength: 2, decoration: InputDecoration(counterText: '', hintText: 'مثلاً 25', errorText: _err('age'), errorMaxLines: 3)))),
            const SizedBox(width: 12),
            Expanded(flex: 2, child: Labelled('وسيلة النقل', child: PickField(title: 'اختار الوسيلة', options: _vehicles, value: _vehicle, error: _err('vehicle'), onChanged: (v) => setState(() => _vehicle = v)))),
          ]),
          Panel(
            padding: const EdgeInsetsDirectional.fromSTEB(16, 8, 10, 8),
            child: Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Text('مشتغل توصيل قبل', style: TextStyle(fontWeight: FontWeight.w600)),
                  Text('مو شرط، نعلمك إذا جديد', style: TextStyle(color: c.muted, fontSize: 13)),
                ]),
              ),
              Switch(value: _experienced, onChanged: (v) => setState(() => _experienced = v)),
            ]),
          ),
          const SizedBox(height: 16),
        ],
        Labelled('ملاحظات (اختياري)', child: TextField(controller: _note, minLines: 3, maxLines: 6, maxLength: 500, decoration: const InputDecoration(hintText: 'أي شي تحب نعرفه قبل ما نتصل بيك'))),
      ]),
    );
  }
}

class _Side extends StatelessWidget {
  const _Side({required this.art, required this.title, required this.text, required this.on, required this.onTap});
  final String art, title, text;
  final bool on;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Pressable(
      haptic: true,
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 220),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 16),
        decoration: BoxDecoration(color: on ? c.brandSoft : c.surface, borderRadius: BorderRadius.circular(22), border: Border.all(color: on ? c.brand : c.line, width: 2)),
        child: Column(children: [
          AnimatedScale(scale: on ? 1.1 : 1, duration: const Duration(milliseconds: 260), curve: Curves.easeOutBack, child: Art(art, size: 58)),
          const SizedBox(height: 10),
          Text(title, textAlign: TextAlign.center, style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: on ? c.brand : c.ink)),
          Text(text, textAlign: TextAlign.center, style: TextStyle(color: c.muted, fontSize: 13)),
        ]),
      ),
    );
  }
}

class _Sent extends StatelessWidget {
  const _Sent(this.a);
  final Json a;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final (label, color) = switch (a['state']) { 'accepted' => ('مقبول', c.success), 'rejected' => ('مو هالمرة', c.muted), 'contacted' => ('تواصلنا وياك', c.goldInk), _ => ('قيد المراجعة', c.goldInk) };
    return Panel(
      padding: const EdgeInsets.all(14),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
        Art(a['kind'] == 'driver' ? 'scooter' : 'store', size: 36),
        const SizedBox(width: 12),
        Expanded(child: Text(a['kind'] == 'driver' ? 'طلبك كسايق' : 'طلب ${a['business']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700))),
        Tag(label, color: color),
      ]),
        if (a['state'] == 'accepted') Padding(padding: const EdgeInsets.only(top: 10), child: Text('نزل تطبيق $partnerName وادخل برقمك. الرمز يوصلك من الإدارة، ومن هناك ${a['kind'] == 'driver' ? 'تستلم التوصيلات' : 'تضيف قائمتك'}.', style: TextStyle(color: c.muted, height: 1.6))),
      ]),
    );
  }
}
