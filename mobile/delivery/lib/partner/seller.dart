import 'dart:convert';

import 'package:file_selector/file_selector.dart';
import 'package:flutter/services.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/config.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/pick.dart';
import '../core/print/printer_page.dart';
import '../core/print/slips.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import '../customer/addresses.dart';
import '../customer/cart.dart' show BottomBox, Segments;
import '../customer/services.dart';
import '../demo/demo.dart';
import 'state.dart';

typedef Size = ({String name, int price});

/// An item as its seller sees it: what customers see now, and what waits for the management.
class SellerItem {
  SellerItem(this.json)
      : id = json['id'] as int?,
        live = Look(json),
        change = json['change'] as Json?,
        available = json['available'] != false;
  final Json json;
  final int? id;
  final Look live;
  final Json? change;
  final bool available;
  int? get changeId => change?['id'] as int?;
  bool get rejected => change?['state'] == 'rejected';
  bool get waiting => change?['state'] == 'pending';
  String? get reason => change?['reason'] as String?;

  /// What they last entered.
  Look get wants => change?['wants'] is Map ? Look(change!['wants'] as Json, photo: live.image) : live;
}

class Look {
  Look(Json j, {String? photo})
      : name = '${j['name']}',
        section = '${j['section'] ?? ''}',
        description = j['description'] as String?,
        price = (j['price'] as num).round(),
        sizes = [for (final s in (j['sizes'] as List? ?? const [])) (name: '${(s as Map)['name']}', price: (s['price'] as num).round())],
        image = j['image'] as String? ?? photo;
  final String name, section;
  final String? description, image;
  final int price;
  final List<Size> sizes;
  String get priceText => sizes.length > 1 ? 'من ${money(price)}' : money(price);
}

/// The whole of a seller's store, as the server answers every change.
class SellerStore {
  SellerStore(this.json)
      : store = Store(json['store'] as Json),
        items = [for (final i in json['items'] as List) SellerItem(i as Json)],
        sections = [for (final s in json['sections'] as List) s as Json],
        steps = (json['steps'] as Json).cast<String, bool>(),
        openRequested = json['open_requested'] == true;
  final Json json;
  final Store store;
  final List<SellerItem> items;
  final List<Json> sections;
  final Map<String, bool> steps;
  final bool openRequested;
  Json get own => json['store'] as Json;
  bool get active => own['active'] == true;
  bool get trusted => own['trusted'] == true;
  Json? get change => own['change'] as Json?;

  /// A detail as last entered.
  Object? wants(String key) => (change?['wants'] as Map?)?[key] ?? own[key];

  /// Sections in the store's order, then the ones that only wait.
  List<String> get names => {for (final s in sections) '${s['name']}', for (final i in items) i.wants.section}.where((s) => s.isNotEmpty).toList();
}

void _bad(BuildContext context, String m) => toast(context, m, bad: true);
Future<T?> _go<T>(BuildContext context, Widget page) => Navigator.push<T>(context, MaterialPageRoute(builder: (_) => page));

/// "قائمتي": the seller fills in their own store and menu, and sees what waits for approval.
class SellerPage extends StatefulWidget {
  const SellerPage(this.store, {super.key});
  final int store;
  @override
  State<SellerPage> createState() => _SellerPageState();
}

class _SellerPageState extends State<SellerPage> {
  SellerStore? _s;
  ApiError? _error;
  String _q = '';
  bool _asking = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (_error != null) setState(() => _error = null);
    try {
      final s = SellerStore(await context.readWork.sellerGet(widget.store, 'mine'));
      if (mounted) setState(() => _s = s);
    } on ApiError catch (e) {
      if (!mounted) return;
      _s == null ? setState(() => _error = e) : toast(context, e.message, bad: true);
    }
  }

  /// A page came back with the store as it is now.
  Future<void> _open(Widget page) async {
    final s = await _go<SellerStore>(context, page);
    if (s != null && mounted) setState(() => _s = s);
  }

  Future<void> _set(SellerItem i, bool on) async {
    HapticFeedback.selectionClick();
    final ok = await attempt(context, () => context.readWork.setAvailable(widget.store, i.id!, on), _bad);
    if (!mounted || !ok) return;
    toast(context, on ? '${i.live.name} رجع للقائمة' : '${i.live.name} انكتب عليه خلص');
    await _load();
  }

  Future<void> _rename(Json section) async {
    final field = TextEditingController(text: '${(section['change'] as Map?)?['wants'] ?? section['name']}');
    final name = await sheet<String>(
      context,
      (context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          const Text('اسم القسم', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
          const SizedBox(height: 14),
          TextField(controller: field, autofocus: true, maxLength: 40, onSubmitted: (v) => Navigator.pop(context, v), decoration: const InputDecoration(counterText: '')),
          const SizedBox(height: 16),
          MainButton('احفظ', onTap: () => Navigator.pop(context, field.text)),
        ]),
      ),
    );
    if (name == null || name.trim().isEmpty || !mounted) return;
    try {
      final s = SellerStore(await context.readWork.seller(widget.store, 'sections/${section['id']}', {'name': name.trim()}));
      if (mounted) setState(() => _s = s);
    } on ApiError catch (e) {
      if (mounted) _bad(context, e.message);
    }
  }

  Future<void> _askToOpen() async {
    setState(() => _asking = true);
    try {
      final s = SellerStore(await context.readWork.seller(widget.store, 'open'));
      if (!mounted) return;
      setState(() => _s = s);
      HapticFeedback.mediumImpact();
      toast(context, 'وصل طلبك للإدارة. يراجعون القائمة ويفتحون المحل.');
    } on ApiError catch (e) {
      if (mounted) _bad(context, e.message);
    } finally {
      if (mounted) setState(() => _asking = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final s = _s;
    final waiting = s == null ? 0 : s.items.where((i) => i.waiting).length + (s.change?['state'] == 'pending' ? 1 : 0);
    final rejected = s == null ? const <SellerItem>[] : [for (final i in s.items) if (i.rejected) i];
    return Scaffold(
      appBar: AppBar(title: const Text('قائمتي')),
      floatingActionButton: s == null
          ? null
          : Pressable(
              haptic: true,
              label: 'صنف جديد',
              onTap: () => _open(ItemPage(s)),
              child: Container(
                height: 58,
                padding: const EdgeInsets.symmetric(horizontal: 22),
                decoration: BoxDecoration(color: c.brand, borderRadius: BorderRadius.circular(58), boxShadow: [BoxShadow(color: c.shadow, blurRadius: 18, offset: const Offset(0, 8))]),
                child: const Row(mainAxisSize: MainAxisSize.min, children: [Icon(Icons.add_rounded, color: Colors.white), SizedBox(width: 8), Text('صنف جديد', style: TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w700))]),
              ),
            ),
      body: _error != null
          ? Blank(art: 'plate', title: 'ما انفتحت القائمة', text: _error!.message, action: 'حاول مرة ثانية', onAction: _load)
          : s == null
              ? Shimmer(child: ListView(padding: const EdgeInsets.all(20), children: [const Bone(height: 170, radius: 22), const SizedBox(height: 18), for (var i = 0; i < 6; i++) const Padding(padding: EdgeInsets.only(bottom: 14), child: Bone(height: 76))]))
              : RefreshIndicator(
                  color: c.brand,
                  onRefresh: _load,
                  child: ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 110), children: [
                    if (!s.active) Rise(child: _Setup(s, busy: _asking, onAsk: _askToOpen, onDetails: () => _open(DetailsPage(s)), onHours: () => _open(HoursPage(s)), onItem: () => _open(ItemPage(s)))),
                    if (!s.active) const SizedBox(height: 14),
                    Row(children: [
                      for (final (i, (art, label, page)) in [('store', 'معلومات المحل', () => DetailsPage(s)), ('clock', 'الدوام', () => HoursPage(s)), ('receipt', 'من ملف Excel', () => ImportPage(s.store.id)), ('money', 'مستحقاتي', () => DuesPage(s.store.id))].indexed) ...[
                        if (i > 0) const SizedBox(width: 8),
                        Expanded(child: _Shortcut(art, label, onTap: () => _open(page()))),
                      ],
                    ]),
                    if (rejected.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 14), child: Notice('${rejected.length == 1 ? 'صنف رجع' : '${itemsCount(rejected.length)} رجعت'} من الإدارة. افتحه وعدله وراح ينرسل مرة ثانية.', icon: Icons.undo_rounded, color: c.danger)),
                    if (waiting > 0) Padding(padding: const EdgeInsets.only(top: 14), child: Notice('الجديد والمتغير ينتظر موافقة الإدارة. الزباين يشوفون القديم لحد ما توافق.', icon: Icons.hourglass_top_rounded)),
                    if (s.items.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 16), child: TextField(onChanged: (v) => setState(() => _q = v.trim()), decoration: const InputDecoration(hintText: 'دور على صنف', prefixIcon: Icon(Icons.search_rounded)))),
                    if (s.items.isEmpty) const Padding(padding: EdgeInsets.only(top: 30), child: Blank(art: 'plate', title: 'قائمتك فارغة', text: 'ضيف أول صنف، أو جيب القائمة كلها من ملف Excel.')),
                    for (final name in [...s.names, if (s.items.any((i) => i.wants.section.isEmpty)) ''])
                      if (s.items.any((i) => i.wants.section == name && i.wants.name.contains(_q))) ...[
                        Padding(
                          padding: const EdgeInsets.only(top: 18, bottom: 2),
                          child: Row(children: [
                            Expanded(child: Text(name.isEmpty ? 'بدون قسم' : name, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700))),
                            if (s.sections.where((x) => x['name'] == name).firstOrNull case final Json section) ...[
                              if (section['change'] is Map) Tag('ينتظر الموافقة', color: c.goldInk),
                              IconButton(tooltip: 'غير اسم القسم', icon: Icon(Icons.edit_rounded, size: 19, color: c.muted), onPressed: () => _rename(section)),
                            ],
                          ]),
                        ),
                        for (final i in s.items)
                          if (i.wants.section == name && i.wants.name.contains(_q)) _Row(i, onTap: () => _open(ItemPage(s, item: i)), onSet: (on) => _set(i, on)),
                      ],
                  ]),
                ),
    );
  }
}

class _Shortcut extends StatelessWidget {
  const _Shortcut(this.art, this.label, {required this.onTap});
  final String art, label;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => Pressable(
        onTap: onTap,
        haptic: true,
        label: label,
        child: Panel(
          padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 4),
          child: ExcludeSemantics(child: Column(children: [Art(art, size: 34), const SizedBox(height: 6), SizedBox(height: 34 * MediaQuery.textScalerOf(context).scale(1), child: Center(child: Text(label, maxLines: 2, textAlign: TextAlign.center, style: const TextStyle(fontSize: 12, height: 1.3, fontWeight: FontWeight.w600))))])),
        ),
      );
}

/// What is left before customers can see the store.
class _Setup extends StatelessWidget {
  const _Setup(this.s, {required this.busy, required this.onAsk, required this.onDetails, required this.onHours, required this.onItem});
  final SellerStore s;
  final bool busy;
  final VoidCallback onAsk, onDetails, onHours, onItem;

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final steps = [
      ('items', 'ضيف 3 أصناف أو أكثر', onItem),
      ('logo', 'حط شعار أو صورة للمحل', onDetails),
      ('place', 'حدد مكانك على الخريطة', onDetails),
      ('phone', 'رقم يتصل عليه السايق', onDetails),
      ('hours', 'أوقات الدوام', onHours),
    ];
    final done = steps.where((x) => s.steps[x.$1] == true).length;
    final ready = steps.every((x) => s.steps[x.$1] == true || x.$1 == 'hours');
    return Container(
      padding: const EdgeInsets.all(18),
      decoration: BoxDecoration(color: c.wall, borderRadius: BorderRadius.circular(24)),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Expanded(child: Text(s.openRequested ? 'الإدارة دا تراجع محلك' : 'جهز محلك للافتتاح', style: const TextStyle(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w700))),
          Text('$done من ${steps.length}', style: TextStyle(color: c.gold, fontWeight: FontWeight.w700)),
        ]),
        const SizedBox(height: 12),
        ClipRRect(
          borderRadius: BorderRadius.circular(8),
          child: TweenAnimationBuilder(tween: Tween(begin: 0.0, end: done / steps.length), duration: const Duration(milliseconds: 700), curve: Curves.easeOutCubic, builder: (_, v, _) => LinearProgressIndicator(value: v, minHeight: 8, color: c.gold, backgroundColor: Colors.white24)),
        ),
        const SizedBox(height: 8),
        for (final (key, label, open) in steps)
          Pressable(
            onTap: open,
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 8),
              child: Row(children: [
                Icon(s.steps[key] == true ? Icons.check_circle_rounded : Icons.radio_button_unchecked_rounded, color: s.steps[key] == true ? c.gold : Colors.white54, size: 22),
                const SizedBox(width: 10),
                Expanded(child: Text(label, style: TextStyle(color: s.steps[key] == true ? Colors.white70 : Colors.white, fontWeight: FontWeight.w600))),
                if (s.steps[key] != true) const Icon(Icons.chevron_right_rounded, color: Colors.white54),
              ]),
            ),
          ),
        if (s.openRequested)
          const Padding(padding: EdgeInsets.only(top: 6), child: Text('تكدر تكمل تعديل القائمة. يفتح المحل أول ما توافق الإدارة.', style: TextStyle(color: Color(0xFFD5DDFF))))
        else ...[
          const SizedBox(height: 8),
          MainButton('اطلب فتح المحل', icon: Icons.storefront_rounded, color: c.successFill, busy: busy, onTap: ready ? onAsk : null),
        ],
      ]),
    );
  }
}

class _Row extends StatelessWidget {
  const _Row(this.item, {required this.onTap, required this.onSet});
  final SellerItem item;
  final VoidCallback onTap;
  final ValueChanged<bool> onSet;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final w = item.wants;
    return Pressable(
      scale: .985,
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 8),
        child: Row(children: [
          AnimatedOpacity(duration: const Duration(milliseconds: 200), opacity: item.available ? 1 : .5, child: SizedBox.square(dimension: 62, child: Photo(url: w.image, art: 'plate', artSize: 40, radius: 16))),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(w.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700)),
              Wrap(spacing: 8, crossAxisAlignment: WrapCrossAlignment.center, children: [
                Text(w.priceText, style: TextStyle(color: c.brand, fontWeight: FontWeight.w600)),
                if (item.id != null && item.change != null && item.live.priceText != w.priceText) Text(item.live.priceText, style: TextStyle(color: c.muted, fontSize: 13, decoration: TextDecoration.lineThrough)),
              ]),
              if (item.rejected) Text('رجع: ${item.reason}', maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.danger, fontSize: 13, fontWeight: FontWeight.w600)) else if (item.waiting) Text('ينتظر الموافقة', style: TextStyle(color: c.goldInk, fontSize: 13, fontWeight: FontWeight.w600)) else if (!item.available) Text('خلص', style: TextStyle(color: c.muted, fontSize: 13)),
            ]),
          ),
          if (item.id != null) Semantics(label: 'متوفر', child: Switch(value: item.available, onChanged: onSet)) else Icon(Icons.chevron_right_rounded, color: c.muted),
        ]),
      ),
    );
  }
}

/// One price: digits only, whoever's digits they are.
class _PriceField extends StatelessWidget {
  const _PriceField(this.controller, {this.error});
  final TextEditingController controller;
  final String? error;
  @override
  Widget build(BuildContext context) => TextField(
        controller: controller,
        keyboardType: TextInputType.number,
        inputFormatters: [FilteringTextInputFormatter.allow(RegExp('[0-9٠-٩۰-۹]')), LengthLimitingTextInputFormatter(9)],
        decoration: InputDecoration(hintText: 'بالدينار', suffixText: 'د.ع', errorText: error),
      );
}

/// Add an item or change one.
class ItemPage extends StatefulWidget {
  const ItemPage(this.store, {super.key, this.item});
  final SellerStore store;
  final SellerItem? item;
  @override
  State<ItemPage> createState() => _ItemPageState();
}

class _ItemPageState extends State<ItemPage> {
  late final Look? _was = widget.item?.wants;
  late final _name = TextEditingController(text: _was?.name), _about = TextEditingController(text: _was?.description), _price = TextEditingController(text: _was == null || _was.sizes.isNotEmpty ? '' : '${_was.price}');
  late final _sizes = [for (final s in _was?.sizes ?? const <Size>[]) (TextEditingController(text: s.name), TextEditingController(text: '${s.price}'))];
  late String _section = _was?.section ?? (widget.store.names.length == 1 ? widget.store.names.first : '');
  late bool _many = _sizes.isNotEmpty;
  late final _sections = [...widget.store.names];
  Uint8List? _photo;
  bool _busy = false;
  String? _wrong, _problem;

  @override
  void dispose() {
    for (final t in [_name, _about, _price, for (final (n, p) in _sizes) ...[n, p]]) {
      t.dispose();
    }
    super.dispose();
  }

  int _int(TextEditingController t) => int.tryParse(latinDigits(t.text)) ?? 0;
  String? _err(String key) => _wrong == key ? _problem : null;
  void _fix(String key, String message) => setState(() {
        _wrong = key;
        _problem = message;
      });

  Future<void> _newSection() async {
    final field = TextEditingController();
    final name = await sheet<String>(
      context,
      (context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          const Text('قسم جديد', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
          const SizedBox(height: 14),
          TextField(controller: field, autofocus: true, maxLength: 40, onSubmitted: (v) => Navigator.pop(context, v), decoration: const InputDecoration(counterText: '', hintText: 'مثلاً: المشويات')),
          const SizedBox(height: 16),
          MainButton('ضيف', onTap: () => Navigator.pop(context, field.text)),
        ]),
      ),
    );
    final n = name?.trim() ?? '';
    if (n.isEmpty || !mounted) return;
    setState(() {
      if (!_sections.contains(n)) _sections.add(n);
      _section = n;
      if (_wrong == 'section') _wrong = null;
    });
  }

  Future<void> _save() async {
    FocusScope.of(context).unfocus();
    if (_name.text.trim().isEmpty) return _fix('name', 'اكتب اسم الصنف');
    if (_section.isEmpty) return _fix('section', 'اختار القسم أو سوي قسم جديد');
    if (!_many && _int(_price) < 1) return _fix('price', 'اكتب السعر');
    final sizes = [for (final (n, p) in _sizes) {'name': n.text.trim(), 'price': _int(p)}];
    if (_many && (sizes.isEmpty || sizes.any((s) => '${s['name']}'.isEmpty || (s['price'] as int) < 1))) return _fix('sizes', 'اكتب اسم وسعر كل حجم');
    if (_many && {for (final s in sizes) s['name']}.length < sizes.length) return _fix('sizes', 'اكو حجمين بنفس الاسم');
    setState(() {
      _busy = true;
      _wrong = null;
    });
    final item = widget.item;
    try {
      final answer = await context.readWork.seller(widget.store.store.id, 'items', {
        'product_id': ?item?.id,
        if (item != null && item.id == null) 'change_id': item.changeId,
        'name': _name.text.trim(), 'description': _about.text.trim(), 'section': _section,
        if (_many) 'sizes': jsonEncode(sizes) else 'price': _int(_price),
      }, _photo == null ? null : photoUpload('photo', _photo!));
      if (!mounted) return;
      HapticFeedback.mediumImpact();
      final s = SellerStore(answer);
      toast(context, s.trusted ? 'انحفظ وصار يظهر للزباين' : 'انحفظ وراح للإدارة حتى توافق');
      Navigator.pop(context, s);
    } on ApiError catch (e) {
      if (mounted) {
        _fix(e.reason, e.message);
        _bad(context, e.message);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _delete() async {
    final i = widget.item!;
    if (!await confirm(context, i.id == null ? 'تحذف هذا الصنف؟' : 'تحذف ${i.live.name} من القائمة؟', text: i.id == null ? null : 'يختفي من الزباين مباشرة. إذا خلص اليوم بس، استخدم المفتاح بدل الحذف.', yes: 'احذف', bad: true) || !mounted) return;
    try {
      final s = SellerStore(await context.readWork.sellerDelete(widget.store.store.id, i.id == null ? 'changes/${i.changeId}' : 'items/${i.id}'));
      if (mounted) Navigator.pop(context, s);
    } on ApiError catch (e) {
      if (mounted) _bad(context, e.message);
    }
  }

  /// Back to what customers see.
  Future<void> _undo() async {
    try {
      final s = SellerStore(await context.readWork.sellerDelete(widget.store.store.id, 'changes/${widget.item!.changeId}'));
      if (mounted) Navigator.pop(context, s);
    } on ApiError catch (e) {
      if (mounted) _bad(context, e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final item = widget.item;
    return Scaffold(
      appBar: AppBar(
        title: Text(item == null ? 'صنف جديد' : 'تعديل الصنف'),
        actions: [if (item != null) IconButton(tooltip: 'احذف', icon: Icon(Icons.delete_outline_rounded, color: c.danger), onPressed: _busy ? null : _delete)],
      ),
      bottomNavigationBar: BottomBox(child: MainButton(widget.store.trusted ? 'احفظ' : 'احفظ وأرسل للموافقة', busy: _busy, onTap: _save)),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 24), children: [
        if (item?.rejected == true) Padding(padding: const EdgeInsets.only(bottom: 14), child: Notice('الإدارة رجعته: ${item!.reason}', icon: Icons.undo_rounded, color: c.danger)),
        Pressable(
          scale: .985,
          label: 'صورة الصنف',
          onTap: () async {
            final p = await pickPhoto(context);
            if (p != null && mounted) setState(() => _photo = p);
          },
          child: Container(
            height: 210,
            clipBehavior: Clip.antiAlias,
            decoration: BoxDecoration(color: c.sunken, borderRadius: BorderRadius.circular(24)),
            child: _photo == null && _was?.image == null
                ? Column(mainAxisAlignment: MainAxisAlignment.center, children: [const Art('camera', size: 62), const SizedBox(height: 8), const Text('ضيف صورة', style: TextStyle(fontWeight: FontWeight.w700)), Text('الصنف بصورة ينطلب أكثر', style: TextStyle(color: c.muted, fontSize: 13))])
                : Stack(fit: StackFit.expand, children: [
                    if (_photo != null) Image.memory(_photo!, fit: BoxFit.cover) else Photo(url: _was!.image, art: 'plate', radius: 0),
                    PositionedDirectional(bottom: 12, end: 12, child: Container(padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7), decoration: BoxDecoration(color: Colors.black54, borderRadius: BorderRadius.circular(30)), child: const Row(mainAxisSize: MainAxisSize.min, children: [Icon(Icons.photo_camera_rounded, color: Colors.white, size: 17), SizedBox(width: 6), Text('غير الصورة', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 13))]))),
                  ]),
          ),
        ),
        const SizedBox(height: 18),
        Labelled('اسم الصنف', child: TextField(controller: _name, maxLength: 80, textInputAction: TextInputAction.next, decoration: InputDecoration(counterText: '', hintText: 'مثلاً: كباب عراقي', errorText: _err('name')))),
        Labelled(
          'القسم',
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final n in _sections) _Pick(n, on: n == _section, onTap: () => setState(() => _section = n)),
              _Pick('قسم جديد', icon: Icons.add_rounded, onTap: _newSection),
            ]),
            if (_err('section') case final String m) Padding(padding: const EdgeInsets.only(top: 8), child: Text(m, style: TextStyle(color: c.danger, fontSize: 13))),
          ]),
        ),
        Labelled('الوصف', child: TextField(controller: _about, maxLength: 300, minLines: 2, maxLines: 4, decoration: InputDecoration(hintText: 'شنو بيه؟ شكد يكفي؟', errorText: _err('description')))),
        Labelled('السعر', child: Segments(labels: const ['سعر واحد', 'أكثر من حجم'], value: _many ? 1 : 0, onChanged: (v) => setState(() {
              _many = v == 1;
              if (_many && _sizes.isEmpty) _sizes.addAll([for (var i = 0; i < 2; i++) (TextEditingController(), TextEditingController())]);
            }))),
        if (!_many)
          _PriceField(_price, error: _err('price'))
        else ...[
          for (final (i, (n, p)) in _sizes.indexed)
            Padding(
              key: ObjectKey(n),
              padding: const EdgeInsets.only(bottom: 10),
              child: Row(children: [
                Expanded(flex: 5, child: TextField(controller: n, maxLength: 40, decoration: InputDecoration(counterText: '', hintText: const ['صغير', 'كبير', 'عائلي'][i % 3]))),
                const SizedBox(width: 8),
                Expanded(flex: 5, child: _PriceField(p)),
                IconButton(tooltip: 'شيل الحجم', icon: Icon(Icons.close_rounded, color: c.muted), onPressed: _sizes.length < 2 ? null : () => setState(() => _sizes.removeAt(i))),
              ]),
            ),
          if (_err('sizes') case final String m) Padding(padding: const EdgeInsets.only(bottom: 10), child: Text(m, style: TextStyle(color: c.danger, fontSize: 13))),
          if (_sizes.length < 12) QuietButton('حجم ثاني', icon: Icons.add_rounded, onTap: () => setState(() => _sizes.add((TextEditingController(), TextEditingController())))),
        ],
        if (item != null && item.id != null && item.change != null) Padding(padding: const EdgeInsets.only(top: 18), child: QuietButton('ارجع للنسخة اللي يشوفوها الزباين', icon: Icons.history_rounded, onTap: _undo)),
      ]),
    );
  }
}

class _Pick extends StatelessWidget {
  const _Pick(this.label, {this.on = false, this.icon, required this.onTap});
  final String label;
  final bool on;
  final IconData? icon;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Semantics(
      selected: on,
      child: Pressable(
        haptic: true,
        onTap: onTap,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
          decoration: BoxDecoration(color: on ? c.brand : c.surface, borderRadius: BorderRadius.circular(30), border: Border.all(color: on ? c.brand : c.line)),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            if (icon != null) ...[Icon(icon, size: 18, color: c.brand), const SizedBox(width: 5)],
            Flexible(child: Text(label, style: TextStyle(fontWeight: FontWeight.w600, color: on ? Colors.white : icon != null ? c.brand : c.ink))),
          ]),
        ),
      ),
    );
  }
}

/// The store as customers meet it: logo, cover, words, phone, place.
class DetailsPage extends StatefulWidget {
  const DetailsPage(this.store, {super.key});
  final SellerStore store;
  @override
  State<DetailsPage> createState() => _DetailsPageState();
}

class _DetailsPageState extends State<DetailsPage> {
  late SellerStore _s = widget.store;
  late final _name = TextEditingController(text: '${_s.wants('name') ?? ''}'), _about = TextEditingController(text: '${_s.wants('description') ?? ''}'), _phone = TextEditingController(text: '${_s.own['phone'] ?? ''}'), _address = TextEditingController(text: '${_s.wants('address') ?? ''}'), _least = TextEditingController(text: '${_s.own['min_order'] ?? 0}');
  late LatLng? _at = place(_s.wants('lat'), _s.wants('lng'));
  Uint8List? _logo, _cover;
  bool _busy = false;
  String? _wrong, _problem;

  /// A photo needs its own request; what has gone up stays up.
  final _sent = <String>{};

  @override
  void dispose() {
    for (final t in [_name, _about, _phone, _address, _least]) {
      t.dispose();
    }
    super.dispose();
  }

  String? _err(String key) => _wrong == key ? _problem : null;

  Future<void> _save() async {
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _wrong = null;
    });
    final work = context.readWork;
    final id = _s.store.id;
    try {
      _s = SellerStore(await work.seller(id, 'details', {
        'name': _name.text.trim(), 'description': _about.text.trim(), 'phone': latinDigits(_phone.text.trim()), 'address': _address.text.trim(), 'min_order': int.tryParse(latinDigits(_least.text)) ?? 0,
        if (_at != null) ...{'lat': double.parse(_at!.latitude.toStringAsFixed(6)), 'lng': double.parse(_at!.longitude.toStringAsFixed(6))},
      }));
      for (final (key, bytes) in [('logo', _logo), ('cover', _cover)]) {
        if (bytes == null || _sent.contains(key)) continue;
        _s = SellerStore(await work.seller(id, 'details', const {}, photoUpload(key, bytes)));
        _sent.add(key);
      }
      if (!mounted) return;
      toast(context, _s.trusted ? 'انحفظت المعلومات' : 'انحفظت، والاسم والصور والمكان ينتظرون موافقة الإدارة');
      Navigator.pop(context, _s);
    } on ApiError catch (e) {
      if (mounted) {
        setState(() {
          _wrong = e.reason;
          _problem = e.message;
        });
        _bad(context, e.message);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _pick(String key) async {
    final p = await pickPhoto(context, longest: key == 'cover' ? 1800 : 900);
    if (p == null || !mounted) return;
    setState(() {
      key == 'cover' ? _cover = p : _logo = p;
      _sent.remove(key);
    });
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final cover = _s.wants('cover') as String?, logo = _s.wants('logo') as String?;
    return Scaffold(
      appBar: AppBar(title: const Text('معلومات المحل')),
      bottomNavigationBar: BottomBox(child: MainButton('احفظ', busy: _busy, onTap: _save)),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 24), children: [
        if (_s.change?['state'] == 'rejected') Padding(padding: const EdgeInsets.only(bottom: 14), child: Notice('الإدارة رجعتها: ${_s.change!['reason']}', icon: Icons.undo_rounded, color: c.danger)),
        SizedBox(
          height: 226,
          child: Stack(children: [
            Positioned.fill(
              bottom: 46,
              child: Pressable(
                scale: .99,
                label: 'صورة الواجهة',
                onTap: () => _pick('cover'),
                child: Container(
                  clipBehavior: Clip.antiAlias,
                  decoration: BoxDecoration(color: c.sunken, borderRadius: BorderRadius.circular(24)),
                  child: _cover != null
                      ? Image.memory(_cover!, fit: BoxFit.cover)
                      : cover != null
                          ? Photo(url: cover, art: 'store', radius: 0)
                          : Column(mainAxisAlignment: MainAxisAlignment.center, children: [Icon(Icons.add_photo_alternate_outlined, size: 38, color: c.muted), const SizedBox(height: 6), Text('صورة الواجهة', style: TextStyle(color: c.muted, fontWeight: FontWeight.w600)), const SizedBox(height: 26)]),
                ),
              ),
            ),
            PositionedDirectional(
              bottom: 0,
              start: 18,
              child: Pressable(
                label: 'شعار المحل',
                onTap: () => _pick('logo'),
                child: Container(
                  width: 96,
                  height: 96,
                  clipBehavior: Clip.antiAlias,
                  decoration: BoxDecoration(color: c.brandSoft, borderRadius: BorderRadius.circular(28), border: Border.all(color: c.surface, width: 4)),
                  child: _logo != null
                      ? Image.memory(_logo!, fit: BoxFit.cover)
                      : logo != null
                          ? Photo(url: logo, art: 'store', radius: 0)
                          : Column(mainAxisAlignment: MainAxisAlignment.center, children: [Icon(Icons.add_a_photo_outlined, color: c.brand), Text('الشعار', style: TextStyle(color: c.brand, fontSize: 12.5, fontWeight: FontWeight.w700))]),
                ),
              ),
            ),
          ]),
        ),
        const SizedBox(height: 20),
        Labelled('اسم المحل', child: TextField(controller: _name, maxLength: 80, decoration: InputDecoration(counterText: '', errorText: _err('name')))),
        Labelled('وصف قصير', child: TextField(controller: _about, maxLength: 300, minLines: 2, maxLines: 3, decoration: InputDecoration(hintText: 'مثلاً: مشويات على الفحم من 1998', errorText: _err('description')))),
        Labelled('رقم المحل', child: TextField(controller: _phone, keyboardType: TextInputType.phone, textDirection: TextDirection.ltr, decoration: InputDecoration(errorText: _err('phone')))),
        Labelled('العنوان', child: TextField(controller: _address, maxLength: 300, decoration: InputDecoration(counterText: '', hintText: 'الشارع وأقرب نقطة دالة', errorText: _err('address')))),
        Labelled(
          'المكان على الخريطة',
          child: Pressable(
            onTap: () async {
              final at = await _go<LatLng>(context, MapPickerPage(start: _at ?? const LatLng(35.4681, 44.3922), title: 'وين محلك؟', tiles: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', find: _at == null));
              if (at != null && mounted) setState(() => _at = at);
            },
            child: Panel(
              child: Row(children: [
                const Art('pin', size: 38),
                const SizedBox(width: 12),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(_at == null ? 'حدد مكانك' : 'المكان محدد', style: const TextStyle(fontWeight: FontWeight.w700)), Text(_at == null ? 'السايق يوصلك منه، وأجرة التوصيل تنحسب عليه' : 'اضغط إذا تريد تغيره', style: TextStyle(color: c.muted, fontSize: 13))])),
                Icon(_at == null ? Icons.chevron_right_rounded : Icons.check_circle_rounded, color: _at == null ? c.muted : c.success),
              ]),
            ),
          ),
        ),
        Labelled('أقل طلب', child: _PriceField(_least, error: _err('min_order'))),
      ]),
    );
  }
}

/// Opening hours by day, and how long an order takes. They count at once.
class HoursPage extends StatefulWidget {
  const HoursPage(this.store, {super.key});
  final SellerStore store;
  @override
  State<HoursPage> createState() => _HoursPageState();
}

class _HoursPageState extends State<HoursPage> {
  late final List<List<String>?> _days = [for (var d = 0; d < 7; d++) _saved == null ? ['10:00', '23:00'] : (_saved![d] as List?)?.cast<String>()];
  List? get _saved => widget.store.own['hours'] as List?;
  late (int, int) _prep = widget.store.store.eta;
  bool _busy = false;

  static TimeOfDay _time(String t) => TimeOfDay(hour: int.parse(t.split(':')[0]), minute: int.parse(t.split(':')[1]));

  Future<void> _set(int d, int side) async {
    final t = await showTimePicker(context: context, initialTime: _time(_days[d]![side]), helpText: side == 0 ? 'يفتح ${weekdays[d]}' : 'يغلق ${weekdays[d]}', confirmText: 'تمام', cancelText: 'رجوع');
    if (t == null || !mounted) return;
    setState(() => _days[d] = side == 0 ? ['${two(t.hour)}:${two(t.minute)}', _days[d]![1]] : [_days[d]![0], '${two(t.hour)}:${two(t.minute)}']);
  }

  Future<void> _save() async {
    if (_days.every((d) => d == null)) return _bad(context, 'لازم يوم واحد مفتوح على الأقل.');
    setState(() => _busy = true);
    try {
      final s = SellerStore(await context.readWork.seller(widget.store.store.id, 'details', {'hours': _days, 'prep_min': _prep.$1, 'prep_max': _prep.$2}));
      if (!mounted) return;
      toast(context, 'انحفظ الدوام');
      Navigator.pop(context, s);
    } on ApiError catch (e) {
      if (mounted) _bad(context, e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    Widget time(int d, int side) => Pressable(
          onTap: () => _set(d, side),
          child: Container(padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 9), decoration: BoxDecoration(color: c.brandSoft, borderRadius: BorderRadius.circular(12)), child: Text(clockOf(_days[d]![side]), style: TextStyle(color: c.brand, fontWeight: FontWeight.w700, fontSize: 13.5))),
        );
    return Scaffold(
      appBar: AppBar(title: const Text('الدوام')),
      bottomNavigationBar: BottomBox(child: MainButton('احفظ', busy: _busy, onTap: _save)),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 24), children: [
        Panel(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
          child: Column(children: [
            for (var d = 0; d < 7; d++)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Row(children: [
                  Switch(value: _days[d] != null, onChanged: (on) => setState(() => _days[d] = on ? [...(_days.whereType<List<String>>().firstOrNull ?? const ['10:00', '23:00'])] : null)),
                  const SizedBox(width: 6),
                  Expanded(child: Text(weekdays[d], maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: FontWeight.w600, color: _days[d] == null ? c.muted : null))),
                  if (_days[d] == null) Text('مغلق', style: TextStyle(color: c.muted)) else ...[time(d, 0), const Padding(padding: EdgeInsets.symmetric(horizontal: 5), child: Text('-')), time(d, 1)],
                ]),
              ),
          ]),
        ),
        const SizedBox(height: 10),
        QuietButton('خلي كل الأيام مثل ${weekdays[_days.indexWhere((d) => d != null).clamp(0, 6)]}', icon: Icons.copy_all_rounded, onTap: () => setState(() {
              final first = _days.whereType<List<String>>().firstOrNull;
              if (first != null) _days.setAll(0, [for (var i = 0; i < 7; i++) [...first]]);
            })),
        const SizedBox(height: 22),
        Labelled(
          'وقت تجهيز الطلب',
          child: Wrap(spacing: 8, runSpacing: 8, children: [
            for (final p in const [(10, 20), (20, 30), (20, 40), (30, 45), (45, 60), (60, 90)]) _Pick('${p.$1} إلى ${p.$2} دقيقة', on: _prep == p, onTap: () => setState(() => _prep = p)),
          ]),
        ),
      ]),
    );
  }
}

/// A whole menu from an Excel file: first what it says, then it goes in.
class ImportPage extends StatefulWidget {
  const ImportPage(this.store, {super.key});
  final int store;
  @override
  State<ImportPage> createState() => _ImportPageState();
}

class _ImportPageState extends State<ImportPage> {
  Upload? _file;
  Json? _answer;
  bool _busy = false;
  String? _problem;

  static Future<Upload?> _fromPhone() async {
    final f = await openFile(acceptedTypeGroups: const [
      XTypeGroup(label: 'Excel', extensions: ['xlsx', 'csv'], mimeTypes: ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/comma-separated-values'], uniformTypeIdentifiers: ['org.openxmlformats.spreadsheetml.sheet', 'public.comma-separated-values-text']),
    ]);
    return f == null ? null : (field: 'file', name: f.name, bytes: await f.readAsBytes());
  }

  Future<void> _pick() async {
    try {
      final Upload? f = await (context.readWork.api.transport is DemoServer ? (field: 'file', name: 'menu.xlsx', bytes: const <int>[]) : _fromPhone());
      if (f == null || !mounted) return;
      _file = f;
      await _send(false);
    } on PlatformException {
      if (mounted) _bad(context, 'ما كدرنا نفتح الملف. جرب ملف ثاني.');
    }
  }

  Future<void> _send(bool save) async {
    setState(() {
      _busy = true;
      _problem = null;
    });
    final work = context.readWork;
    try {
      final answer = await work.seller(widget.store, 'import', {'save': save ? 1 : 0}, _file);
      if (!mounted) return;
      if (!save) return setState(() => _answer = answer);
      final s = SellerStore(await work.sellerGet(widget.store, 'mine'));
      if (!mounted) return;
      HapticFeedback.mediumImpact();
      toast(context, s.trusted ? 'انضافت القائمة' : 'انضافت القائمة، وتنتظر موافقة الإدارة');
      Navigator.pop(context, s);
    } on ApiError catch (e) {
      if (mounted) {
        setState(() {
          _problem = e.message;
          _answer = null;
        });
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final counts = _answer?['counts'] as Json?;
    final good = counts == null ? 0 : (counts['new'] as int) + (counts['changed'] as int);
    final looks = {'new': ('جديد', c.success), 'changed': ('يتغير', c.goldInk), 'same': ('نفسه', c.muted), 'error': ('بيه خلل', c.danger)};
    return Scaffold(
      appBar: AppBar(title: const Text('قائمة من ملف Excel')),
      bottomNavigationBar: BottomBox(child: _answer == null ? MainButton('اختار الملف', icon: Icons.upload_file_rounded, busy: _busy, onTap: _pick) : MainButton(good == 0 ? 'ماكو شي جديد بالملف' : 'ضيف ${itemsCount(good)}', busy: _busy, onTap: good == 0 ? null : () => _send(true))),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 24), children: [
        if (_problem != null) Padding(padding: const EdgeInsets.only(bottom: 14), child: Notice(_problem!, icon: Icons.error_outline_rounded, color: c.danger)),
        if (_answer == null) ...[
          for (final (i, (title, text)) in const [('نزل الملف الفارغ', 'بيه الأعمدة وثلاث أمثلة. افتحه بالحاسبة أو الموبايل.'), ('اكتب أصنافك', 'امسح الأمثلة واكتب سطر لكل صنف. إذا عندك أحجام اكتبها هيج: صغير = 5000، كبير = 9000'), ('ارفعه هنا', 'نوريك شنو راح يصير قبل ما نحفظ أي شي. الصور تضيفها بعدين من كل صنف.')].indexed)
            Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: Panel(
                child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Container(width: 36, height: 36, alignment: Alignment.center, decoration: BoxDecoration(color: c.brandSoft, shape: BoxShape.circle), child: Text('${i + 1}', style: TextStyle(color: c.brand, fontWeight: FontWeight.w700))),
                  const SizedBox(width: 12),
                  Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)), Text(text, style: TextStyle(color: c.muted, height: 1.55))])),
                ]),
              ),
            ),
          QuietButton('نزل الملف الفارغ', icon: Icons.download_rounded, height: 54, onTap: () async {
            final ok = await launchUrl(Uri.parse('$server/downloads/menu-template.xlsx'), mode: LaunchMode.externalApplication).catchError((_) => false);
            if (!ok && context.mounted) _bad(context, 'ما انفتح الرابط. حاول من المتصفح.');
          }),
        ] else ...[
          Wrap(spacing: 8, runSpacing: 8, children: [for (final k in looks.entries) if ((counts![k.key] as int) > 0) Tag('${k.value.$1}: ${counts[k.key]}', color: k.value.$2)]),
          const SizedBox(height: 8),
          for (final r in (_answer!['rows'] as List).cast<Json>())
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 9),
              child: Row(children: [
                SizedBox(width: 30, child: Text('${r['line']}', style: TextStyle(color: c.muted))),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text('${r['name']}'.isEmpty ? 'بدون اسم' : '${r['name']}', style: const TextStyle(fontWeight: FontWeight.w600)), Text('${r['error'] ?? r['section']}', style: TextStyle(fontSize: 13, color: r['error'] != null ? c.danger : c.muted))])),
                const SizedBox(width: 8),
                if (r['error'] == null) Text(money((r['price'] as num).round(), unit: false), style: const TextStyle(fontWeight: FontWeight.w600)),
                const SizedBox(width: 10),
                Tag(looks[r['state']]!.$1, color: looks[r['state']]!.$2),
              ]),
            ),
          const SizedBox(height: 10),
          QuietButton('اختار ملف ثاني', icon: Icons.refresh_rounded, onTap: _busy ? null : _pick),
        ],
      ]),
    );
  }
}

/// The store's account with the management: what it sold, the commission, what was paid, what is left.
class DuesPage extends StatefulWidget {
  const DuesPage(this.store, {super.key});
  final int store;
  @override
  State<DuesPage> createState() => _DuesPageState();
}

class _DuesPageState extends State<DuesPage> {
  static const _months = ['كانون الثاني', 'شباط', 'آذار', 'نيسان', 'أيار', 'حزيران', 'تموز', 'آب', 'أيلول', 'تشرين الأول', 'تشرين الثاني', 'كانون الأول'];
  Json? _d;
  ApiError? _error;
  int _asked = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load([String? month]) async {
    final ask = ++_asked;
    if (_error != null) setState(() => _error = null);
    try {
      final d = await context.readWork.sellerGet(widget.store, 'dues', {'month': month});
      if (mounted && ask == _asked) setState(() => _d = d);
    } on ApiError catch (e) {
      if (mounted && ask == _asked) setState(() => _error = e);
    }
  }

  void _move(int by) {
    final p = '${_d!['month']}'.split('-').map(int.parse).toList();
    final m = DateTime(p[0], p[1] + by);
    if (m.isAfter(DateTime.now())) return;
    _load('${m.year}-${two(m.month)}');
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final d = _d;
    int n(String k) => (d![k] as num).round();
    final month = d == null ? null : '${d['month']}'.split('-').map(int.parse).toList();
    return Scaffold(
      appBar: AppBar(title: const Text('مستحقاتي'), actions: [if (d != null) IconButton(tooltip: 'اطبع الكشف', icon: const Icon(Icons.print_outlined), onPressed: () => printSlips(context, context.readWork.prefs, (p) => [duesSlip(context.readWork.stores.where((s) => s.id == widget.store).firstOrNull?.name ?? '', d, '${_months[month![1] - 1]} ${month[0]}', wide: !p.paper.roll)]))]),
      body: _error != null && d == null
          ? Blank(art: 'money', title: 'ما انفتح الحساب', text: _error!.message, action: 'حاول مرة ثانية', onAction: _load)
          : d == null
              ? Shimmer(child: ListView(padding: const EdgeInsets.all(20), children: [const Bone(height: 150, radius: 24), const SizedBox(height: 18), for (var i = 0; i < 6; i++) const Padding(padding: EdgeInsets.only(bottom: 14), child: Bone(height: 58))]))
              : ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 40), children: [
                  Rise(
                    child: Container(
                      padding: const EdgeInsets.all(20),
                      decoration: BoxDecoration(color: c.wall, borderRadius: BorderRadius.circular(24)),
                      child: Row(children: [
                        Expanded(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text(n('balance') < 0 ? 'مطلوب منك للإدارة' : 'إلك عند الإدارة', style: const TextStyle(color: Color(0xFFD5DDFF))),
                            Rolling(money(n('balance').abs()), style: const TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w700)),
                            Text('العمولة ${'${d['commission_percent']}'.replaceFirst(RegExp(r'\.0$'), '')}% من مبلغ الأصناف', style: const TextStyle(color: Color(0xFFD5DDFF), fontSize: 13)),
                          ]),
                        ),
                        const Art.light('money', size: 62),
                      ]),
                    ),
                  ),
                  const SizedBox(height: 14),
                  Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
                    IconButton(tooltip: 'الشهر السابق', icon: const Icon(Icons.chevron_left_rounded), onPressed: () => _move(-1)),
                    Text('${_months[month![1] - 1]} ${month[0]}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                    IconButton(tooltip: 'الشهر التالي', icon: const Icon(Icons.chevron_right_rounded), onPressed: () => _move(1)),
                  ]),
                  Row(children: [
                    for (final (i, (label, value)) in [('مبيعات', n('sales')), ('العمولة', n('commission')), ('استلمت', n('paid'))].indexed) ...[
                      if (i > 0) const SizedBox(width: 8),
                      Expanded(child: Panel(padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 6), child: Column(children: [FittedBox(child: Text(money(value, unit: false), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 17))), Text(label, style: TextStyle(color: c.muted, fontSize: 12.5))]))),
                    ],
                  ]),
                  const SizedBox(height: 8),
                  if ((d['rows'] as List).isEmpty) const Padding(padding: EdgeInsets.only(top: 40), child: Blank(art: 'receipt', title: 'ماكو حركة بهذا الشهر')),
                  for (final r in (d['rows'] as List).cast<Json>())
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 10),
                      child: Row(children: [
                        Art(switch (r['kind']) { 'sale' => 'bags', 'payment' => 'money', _ => 'receipt' }, size: 32),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text(switch (r['kind']) { 'sale' => 'طلب ${r['number'] ?? ''}', 'payment' => (r['amount'] as num) < 0 ? 'استلمت من الإدارة' : 'دفعت للإدارة', _ => 'تصحيح' }, style: const TextStyle(fontWeight: FontWeight.w600)),
                            Text([day(DateTime.parse('${r['at']}')), if (r['kind'] == 'sale') 'عمولة ${money((r['commission'] as num).round(), unit: false)}', if (r['cash_at_store'] == true) 'الزبون دفعلك بالمحل', if (r['note'] != null) '${r['note']}'].join(' · '), style: TextStyle(color: c.muted, fontSize: 13)),
                          ]),
                        ),
                        Text(money((r['amount'] as num).round(), unit: false), textDirection: TextDirection.ltr, style: TextStyle(fontWeight: FontWeight.w700, color: (r['amount'] as num) < 0 ? c.danger : c.success)),
                      ]),
                    ),
                ]),
    );
  }
}
