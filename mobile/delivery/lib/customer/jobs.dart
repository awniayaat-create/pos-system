import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'auth.dart';
import 'home.dart';
import 'services.dart';
import 'state.dart';

IconData tradeIcon(String trade) => switch (trade) {
      'electrician' => Icons.bolt_rounded,
      'plumber' => Icons.plumbing_rounded,
      'cooling' => Icons.ac_unit_rounded,
      'builder' => Icons.foundation_rounded,
      'painter' => Icons.format_paint_rounded,
      'carpenter' => Icons.carpenter_rounded,
      'smith' => Icons.hardware_rounded,
      'mechanic' => Icons.car_repair_rounded,
      'phones' => Icons.phonelink_setup_rounded,
      'chauffeur' => Icons.directions_car_rounded,
      'cook' => Icons.soup_kitchen_rounded,
      'waiter' => Icons.room_service_rounded,
      'seller' => Icons.storefront_rounded,
      'accountant' => Icons.calculate_rounded,
      'designer' => Icons.draw_rounded,
      'teacher' => Icons.school_rounded,
      'nurse' => Icons.medical_services_rounded,
      'tailor' => Icons.content_cut_rounded,
      'barber' => Icons.face_rounded,
      'cleaner' => Icons.cleaning_services_rounded,
      'guard' => Icons.security_rounded,
      _ => Icons.handyman_rounded,
    };

String yearsCount(int n) => count(n, 'سنة', 'سنتين', 'سنوات', 'سنة');

/// People looking for work: anyone can look, and offer their own.
class JobsPage extends StatefulWidget {
  const JobsPage({super.key});
  @override
  State<JobsPage> createState() => _JobsPageState();
}

class _JobsPageState extends State<JobsPage> {
  final _q = TextEditingController();
  final _rows = <Json>[];
  Json? _data;
  ApiError? _error;
  String? _trade;
  int _page = 1, _asked = 0;
  bool _more = false, _loading = false;
  Timer? _typing;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _typing?.cancel();
    _q.dispose();
    super.dispose();
  }

  Future<void> _load({int page = 1}) async {
    final ask = ++_asked; // an older, slower answer must not replace a newer one
    setState(() {
      _error = null;
      _loading = true;
    });
    try {
      final data = await context.readShop.api.get('market/workers', {'q': _q.text.trim().isEmpty ? null : _q.text.trim(), 'trade': _trade, 'page': page});
      if (!mounted || ask != _asked) return;
      setState(() {
        _data = data;
        _page = page;
        if (page == 1) _rows.clear();
        _rows.addAll((data['workers'] as List).cast<Json>());
        _more = data['more'] == true;
      });
    } on ApiError catch (e) {
      if (!mounted || ask != _asked) return;
      _data == null ? setState(() => _error = e) : toast(context, e.message, bad: true);
    } finally {
      if (mounted && ask == _asked) setState(() => _loading = false);
    }
  }

  Future<void> _mine() async {
    if (!await needAccount(context) || !mounted) return;
    await go<void>(context, const WorkerFormPage());
    if (mounted) unawaited(_load());
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('باحثون عن العمل')),
        bottomNavigationBar: _data == null ? null : _Foot(child: MainButton('اعرض شغلك هنا', icon: Icons.badge_outlined, onTap: _mine)),
        body: Loaded(data: _data, error: _error, retry: _load, builder: _list),
      );

  Widget _list(Json d) {
    final c = context.c;
    final offered = {...(d['offered'] as List).cast<String>(), ?_trade};
    final trades = [for (final t in (d['trades'] as List).cast<Json>()) if (offered.contains(t['key'])) t];
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(physics: const AlwaysScrollableScrollPhysics(), keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag, padding: const EdgeInsets.fromLTRB(20, 4, 20, 24), children: [
        const Notice('لا تدفع أي مبلغ للحصول على وظيفة. التطبيق يعرفكم على بعض فقط، والاتفاق بينكم.'),
        const SizedBox(height: 14),
        TextField(
          controller: _q,
          textInputAction: TextInputAction.search,
          onChanged: (_) {
            _typing?.cancel();
            _typing = Timer(const Duration(milliseconds: 400), _load);
          },
          decoration: const InputDecoration(hintText: 'دور بالاسم أو المهنة أو المنطقة', prefixIcon: Icon(Icons.search_rounded)),
        ),
        if (trades.length > 1)
          SizedBox(
            height: 66,
            child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(vertical: 12), children: [
              for (final t in [{'key': null, 'label': 'الكل'}, ...trades])
                Padding(
                  padding: const EdgeInsetsDirectional.only(end: 8),
                  child: Pressable(
                    onTap: () {
                      setState(() => _trade = t['key'] as String?);
                      _load();
                    },
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 180),
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      alignment: Alignment.center,
                      decoration: BoxDecoration(color: _trade == t['key'] ? c.brand : c.surface, borderRadius: BorderRadius.circular(13), border: Border.all(color: _trade == t['key'] ? c.brand : c.line)),
                      child: Text('${t['label']}', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5, color: _trade == t['key'] ? Colors.white : c.ink)),
                    ),
                  ),
                ),
            ]),
          )
        else
          const SizedBox(height: 14),
        AnimatedOpacity(
          opacity: _loading && _page == 1 ? .5 : 1,
          duration: const Duration(milliseconds: 150),
          child: _rows.isEmpty
              ? Blank(art: 'jobs', title: _q.text.isEmpty && _trade == null ? 'بعد محد عرض شغله' : 'ما لكينا أحد', text: _q.text.isEmpty && _trade == null ? 'كن أول واحد: اكتب مهنتك وخبرتك والناس تتصل بيك.' : 'جرب كلمة ثانية أو مهنة ثانية.')
              : Column(children: [for (final (i, w) in _rows.indexed) Rise(key: ValueKey(w['id']), index: i, child: Padding(padding: const EdgeInsets.only(bottom: 12), child: _WorkerCard(w)))]),
        ),
        if (_more) QuietButton(_loading ? 'لحظة...' : 'شوف أكثر', onTap: _loading ? null : () => _load(page: _page + 1)),
      ]),
    );
  }
}

class _Foot extends StatelessWidget {
  const _Foot({required this.child});
  final Widget child;
  @override
  Widget build(BuildContext context) => Container(
        padding: EdgeInsets.fromLTRB(20, 12, 20, 14 + MediaQuery.paddingOf(context).bottom + MediaQuery.viewInsetsOf(context).bottom),
        decoration: BoxDecoration(color: context.c.surface, border: Border(top: BorderSide(color: context.c.line))),
        child: child,
      );
}

class _TradeBadge extends StatelessWidget {
  const _TradeBadge(this.trade, {this.size = 54});
  final String trade;
  final double size;
  @override
  Widget build(BuildContext context) {
    final blue = Theme.of(context).brightness == Brightness.dark ? const Color(0xFF8DBDEB) : const Color(0xFF2F6FA8);
    return Container(width: size, height: size, decoration: BoxDecoration(color: blue.withValues(alpha: .13), borderRadius: BorderRadius.circular(size * .32)), child: Icon(tradeIcon(trade), size: size * .5, color: blue));
  }
}

class _WorkerCard extends StatelessWidget {
  const _WorkerCard(this.w);
  final Json w;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Pressable(
      onTap: () => sheet<void>(context, (_) => _WorkerSheet(w)),
      child: Panel(
        padding: const EdgeInsets.all(14),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          _TradeBadge('${w['trade']}'),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${w['trade_label']}', style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
              Text('${w['name']}، ${w['city']}', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.muted, fontSize: 13.5)),
              if (w['about'] != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text('${w['about']}', maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(height: 1.5, fontSize: 13.5))),
              const SizedBox(height: 8),
              _Facts(w),
            ]),
          ),
        ]),
      ),
    );
  }
}

class _Facts extends StatelessWidget {
  const _Facts(this.w);
  final Json w;
  @override
  Widget build(BuildContext context) => Wrap(spacing: 6, runSpacing: 6, children: [
        Tag((w['experience'] as int) == 0 ? 'بداية الطريق' : 'خبرة ${yearsCount(w['experience'] as int)}', icon: Icons.workspace_premium_outlined, color: context.c.success),
        Tag('العمر ${w['age']}', icon: Icons.person_outline_rounded),
      ]);
}

class _WorkerSheet extends StatefulWidget {
  const _WorkerSheet(this.w);
  final Json w;
  @override
  State<_WorkerSheet> createState() => _WorkerSheetState();
}

class _WorkerSheetState extends State<_WorkerSheet> {
  bool _busy = false;
  String? _phone, _problem;

  Future<void> _call() async {
    if (_phone != null) return dial(context, _phone!);
    if (!await needAccount(context) || !mounted) return;
    setState(() => _busy = true);
    try {
      final phone = '${(await context.readShop.api.post('market/workers/${widget.w['id']}/contact'))['phone']}';
      if (!mounted) return;
      setState(() => _phone = phone);
      await dial(context, phone);
    } on ApiError catch (e) {
      if (mounted) setState(() => _problem = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _report() async {
    if (!await needAccount(context) || !mounted) return;
    if (!await confirm(context, 'تبلغ عن هذا الملف؟', text: 'نراجعه ونشيله إذا بيه شي غلط أو طلب فلوس.', yes: 'بلغ', bad: true) || !mounted) return;
    try {
      await context.readShop.api.post('market/workers/${widget.w['id']}/report');
      if (mounted) setState(() => _problem = 'وصلنا بلاغك، شكراً.');
    } on ApiError catch (e) {
      if (mounted) setState(() => _problem = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final w = widget.w, c = context.c;
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(20, 10, 20, 24),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          _TradeBadge('${w['trade']}', size: 64),
          const SizedBox(width: 14),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${w['name']}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
              Text('${w['trade_label']}، ${w['city']}', style: TextStyle(color: c.muted)),
            ]),
          ),
        ]),
        const SizedBox(height: 14),
        _Facts(w),
        if (w['about'] != null) Padding(padding: const EdgeInsets.only(top: 14), child: Text('${w['about']}', style: const TextStyle(height: 1.7))),
        const SizedBox(height: 16),
        const Notice('اتفقوا على الشغل والسعر قبل البداية، ولا تحول فلوس مقدماً.'),
        if (_problem != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_problem!, textAlign: TextAlign.center, style: TextStyle(color: c.muted))),
        const SizedBox(height: 16),
        MainButton(_phone ?? 'اتصل', icon: Icons.phone_rounded, busy: _busy, onTap: _call),
        TextButton(onPressed: _report, style: TextButton.styleFrom(foregroundColor: c.muted), child: const Text('بلغ عن هذا الملف')),
      ]),
    );
  }
}

/// The customer's own profile: written here, shown once the shop has read it.
class WorkerFormPage extends StatefulWidget {
  const WorkerFormPage({super.key});
  @override
  State<WorkerFormPage> createState() => _WorkerFormPageState();
}

class _WorkerFormPageState extends State<WorkerFormPage> {
  final _name = TextEditingController(), _phone = TextEditingController(), _city = TextEditingController(text: 'كركوك'), _age = TextEditingController(), _years = TextEditingController(), _about = TextEditingController();
  Json? _data;
  ApiError? _error;
  String? _trade, _state, _wrong, _problem;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    for (final t in [_name, _phone, _city, _age, _years, _about]) {
      t.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    final shop = context.readShop;
    try {
      final data = await shop.api.get('market/worker');
      if (!mounted) return;
      final w = data['worker'] as Json?;
      _name.text = '${w?['name'] ?? shop.name}';
      _phone.text = '${w?['phone'] ?? shop.phone}';
      if (w != null) {
        _city.text = '${w['city']}';
        _age.text = '${w['age']}';
        _years.text = '${w['experience']}';
        _about.text = '${w['about'] ?? ''}';
      }
      setState(() {
        _data = data;
        _trade = w?['trade'] as String?;
        _state = w?['state'] as String?;
      });
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Future<void> _save() async {
    setState(() {
      _busy = true;
      _wrong = _problem = null;
    });
    try {
      final w = (await context.readShop.api.call('PUT', 'market/worker', {
        'name': _name.text.trim(), 'phone': latinDigits(_phone.text), 'trade': _trade, 'city': _city.text.trim(),
        'age': int.tryParse(latinDigits(_age.text)), 'experience': int.tryParse(latinDigits(_years.text)) ?? 0, 'about': _about.text.trim().isEmpty ? null : _about.text.trim(),
      }))['worker'] as Json;
      if (!mounted) return;
      setState(() => _state = '${w['state']}');
      toast(context, 'وصلنا ملفك، نراجعه ويظهر للناس.');
    } on ApiError catch (e) {
      if (mounted) {
        setState(() {
          _wrong = e.reason;
          _problem = e.message;
        });
        if (!const ['name', 'phone', 'trade', 'city', 'age', 'experience', 'about'].contains(e.reason)) toast(context, e.message, bad: true);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _delete() async {
    if (!await confirm(context, 'تشيل ملفك؟', text: 'ما يظهر للناس بعد.', yes: 'شيله', bad: true) || !mounted) return;
    try {
      await context.readShop.api.call('DELETE', 'market/worker');
      if (mounted) Navigator.pop(context);
    } on ApiError catch (e) {
      if (mounted) toast(context, e.message, bad: true);
    }
  }

  String? _err(String key) => _wrong == key ? _problem : null;

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Scaffold(
      appBar: AppBar(title: const Text('ملفي المهني'), actions: [if (_state != null) IconButton(tooltip: 'شيل ملفي', icon: const Icon(Icons.delete_outline_rounded), onPressed: _delete)]),
      bottomNavigationBar: _data == null ? null : _Foot(child: MainButton(_state == null ? 'أرسل الملف' : 'احفظ التعديل', busy: _busy, onTap: _save)),
      body: Loaded(
        data: _data,
        error: _error,
        retry: _load,
        builder: (d) => ListView(padding: const EdgeInsets.fromLTRB(20, 4, 20, 24), children: [
          switch (_state) {
            'approved' => Notice('ملفك ظاهر للناس. أي تعديل نراجعه قبل ما يظهر.', icon: Icons.check_circle_outline_rounded, color: c.success),
            'pending' => const Notice('ملفك قيد المراجعة، ويظهر للناس بعد الموافقة.', icon: Icons.hourglass_bottom_rounded),
            'rejected' => Notice('ما نكدر نعرض ملفك بهذا الشكل. عدله وأرسله مرة ثانية.', icon: Icons.error_outline_rounded, color: c.danger),
            _ => const Notice('الخدمة مجانية ولعمر 18 سنة فأكثر. رقمك يشوفه المسجلين بالتطبيق بس.', icon: Icons.info_outline_rounded),
          },
          const SizedBox(height: 18),
          Labelled('الاسم الكامل', child: TextField(controller: _name, maxLength: 80, decoration: InputDecoration(counterText: '', errorText: _err('name')))),
          Labelled('المهنة', child: PickField(title: 'اختار مهنتك', options: {for (final t in (d['trades'] as List).cast<Json>()) '${t['key']}': '${t['label']}'}, value: _trade, error: _err('trade'), onChanged: (v) => setState(() => _trade = v))),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Labelled('العمر', child: TextField(controller: _age, keyboardType: TextInputType.number, maxLength: 2, decoration: InputDecoration(counterText: '', hintText: 'مثلاً 25', errorText: _err('age'), errorMaxLines: 3)))),
            const SizedBox(width: 12),
            Expanded(child: Labelled('سنوات الخبرة', child: TextField(controller: _years, keyboardType: TextInputType.number, maxLength: 2, decoration: InputDecoration(counterText: '', hintText: '0', errorText: _err('experience'), errorMaxLines: 3)))),
          ]),
          Labelled('المدينة والمنطقة', child: TextField(controller: _city, maxLength: 60, decoration: InputDecoration(counterText: '', errorText: _err('city')))),
          Labelled('رقم التواصل', child: TextField(controller: _phone, keyboardType: TextInputType.phone, textDirection: TextDirection.ltr, decoration: InputDecoration(errorText: _err('phone')))),
          Labelled('عن شغلك (اختياري)', child: TextField(controller: _about, minLines: 3, maxLines: 6, maxLength: 500, decoration: InputDecoration(hintText: 'شنو تكدر تسوي؟ ووين اشتغلت قبل؟', errorText: _err('about')))),
        ]),
      ),
    );
  }
}
