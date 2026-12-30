import 'dart:math' as math;

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'cart.dart';
import 'home.dart';
import 'state.dart';

class StorePage extends StatefulWidget {
  const StorePage({super.key, required this.store, this.from = '', this.openItem});
  final Store store;
  final String from;

  /// A dish to open as soon as the menu is here.
  final int? openItem;
  @override
  State<StorePage> createState() => _StorePageState();
}

class _StorePageState extends State<StorePage> {
  static const _cover = 230.0, _tabs = 58.0, _title = 54.0;
  late Store _store = widget.store;
  List<MenuSection>? _sections;
  ApiError? _error;
  final _scroll = ScrollController();
  final _tabScroll = ScrollController();
  final _infoKey = GlobalKey();
  final _cartKey = GlobalKey();
  final _tabKeys = <int, GlobalKey>{};
  int _section = 0;
  bool _jumping = false;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_follow);
    _load();
  }

  @override
  void dispose() {
    _scroll.dispose();
    _tabScroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final (store, sections) = await context.readShop.menu(widget.store.id);
      if (!mounted) return;
      final hits = [for (final s in sections) for (final i in s.items) if (i.popular) i];
      setState(() {
        _store = store;
        _sections = sections;
      });
      if (widget.openItem case final id?) {
        final item = [...hits, for (final s in sections) ...s.items].where((i) => i.id == id).firstOrNull;
        if (item != null) WidgetsBinding.instance.addPostFrameCallback((_) => mounted ? _open(item) : null);
      }
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  /// Rows all have one height, so a section's place is a sum, however long the menu is.
  double get _row => 128 + (MediaQuery.textScalerOf(context).scale(16) - 16).clamp(0, 16) * 5;
  double _top(int section) {
    final collapsed = kToolbarHeight + MediaQuery.paddingOf(context).top;
    var y = _cover + MediaQuery.paddingOf(context).top - collapsed + (_infoKey.currentContext?.size?.height ?? 0);
    for (var i = 0; i < section; i++) {
      y += _title + _sections![i].items.length * _row;
    }
    return y;
  }

  void _follow() {
    if (_jumping || _sections == null) return;
    var at = 0;
    for (var i = 1; i < _sections!.length; i++) {
      if (_scroll.offset >= _top(i) - 60) at = i;
    }
    if (_scroll.position.extentAfter < 4 && _scroll.offset > 0) at = _sections!.length - 1;
    if (at != _section) _light(at);
  }

  void _light(int i) {
    setState(() => _section = i);
    final tab = _tabKeys[i]?.currentContext;
    if (tab != null) Scrollable.ensureVisible(tab, alignment: .5, duration: const Duration(milliseconds: 260), curve: Curves.easeOut);
  }

  Future<void> _jump(int i) async {
    HapticFeedback.selectionClick();
    _jumping = true;
    _light(i);
    final to = math.min(_top(i), _scroll.position.maxScrollExtent);
    context.still ? _scroll.jumpTo(to) : await _scroll.animateTo(to, duration: const Duration(milliseconds: 420), curve: Curves.easeInOutCubic);
    _jumping = false;
  }

  Future<bool> _fromOneStore() async {
    final shop = context.readShop;
    if (shop.cartStore == null || shop.cartStore!.id == _store.id) return true;
    return confirm(context, 'تبدي سلة جديدة؟', text: 'سلتك بيها طلب من ${shop.cartStore!.name}. إذا ضفت من هنا تنمسح السلة القديمة.', yes: 'ابدي جديدة', no: 'خليها');
  }

  Future<void> _open(Item item) async {
    final line = await sheet<CartLine>(context, (_) => ItemSheet(item: item, store: _store), tall: true);
    if (line == null || !mounted || !await _fromOneStore() || !mounted) return;
    context.readShop.add(_store, line);
    toast(context, 'انضاف ${item.name} للسلة');
  }

  Future<void> _set(Item item, int quantity, BuildContext from) async {
    if (item.hasChoices) return _open(item);
    if (quantity > 0 && !await _fromOneStore()) return;
    if (!mounted) return;
    final shop = context.readShop;
    final more = quantity > shop.countOf(item.id);
    shop.setItemQuantity(_store, item, quantity);
    if (more && from.mounted) _fly(item, from);
  }

  /// The dish jumps from its row into the cart bar.
  void _fly(Item item, BuildContext from) {
    if (context.still) return;
    final box = from.findRenderObject() as RenderBox;
    final start = box.localToGlobal(box.size.center(Offset.zero));
    final screen = MediaQuery.sizeOf(context);
    final bar = _cartKey.currentContext?.findRenderObject() as RenderBox?;
    final end = bar != null && bar.attached ? bar.localToGlobal(Offset(bar.size.width - 40, 28)) : Offset(screen.width - 60, screen.height - 60);
    late OverlayEntry entry;
    entry = OverlayEntry(
      builder: (_) => TweenAnimationBuilder(
        tween: Tween(begin: 0.0, end: 1.0),
        duration: const Duration(milliseconds: 560),
        curve: Curves.easeInOutCubic,
        onEnd: () => entry.remove(),
        builder: (_, t, child) {
          final at = Offset.lerp(start, end, t)! - Offset(0, math.sin(t * math.pi) * 110);
          return Positioned(left: at.dx - 28, top: at.dy - 28, child: IgnorePointer(child: Opacity(opacity: t > .9 ? (1 - t) * 10 : 1, child: Transform.scale(scale: 1.15 - .75 * t, child: child))));
        },
        child: Art(item.art, size: 56),
      ),
    );
    Overlay.of(context).insert(entry);
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final shop = context.shop;
    final sections = _sections;
    return Scaffold(
      body: Stack(children: [
        CustomScrollView(
          controller: _scroll,
          slivers: [
            SliverAppBar(
              pinned: true,
              expandedHeight: _cover,
              backgroundColor: c.surface,
              automaticallyImplyLeading: false,
              leadingWidth: 64,
              leading: Center(child: RoundButton(Icons.arrow_back_rounded, label: 'رجوع', size: 40, onTap: () => Navigator.pop(context))),
              title: ListenableBuilder(
                listenable: _scroll,
                builder: (_, _) {
                  final t = _scroll.hasClients ? ((_scroll.offset - 130) / 50).clamp(0.0, 1.0) : 0.0;
                  return Opacity(opacity: t, child: Transform.translate(offset: Offset(0, 10 * (1 - t)), child: Text(_store.name)));
                },
              ),
              actions: [
                RoundButton(Icons.search_rounded, label: 'بحث بالقائمة', size: 40, onTap: sections == null ? null : () => _searchMenu(sections)),
                const SizedBox(width: 8),
                FavoriteButton(_store.id),
                const SizedBox(width: 12),
              ],
              flexibleSpace: FlexibleSpaceBar(
                stretchModes: const [StretchMode.zoomBackground],
                background: Hero(tag: 'store-${widget.from}-${_store.id}', child: Material(type: MaterialType.transparency, child: StoreFront(_store, artSize: 150))),
              ),
            ),
            SliverToBoxAdapter(child: _Info(_store, key: _infoKey)),
            if (_error != null) SliverFillRemaining(hasScrollBody: false, child: Blank(art: 'plate', title: 'ما انفتحت القائمة', text: _error!.message, action: 'حاول مرة ثانية', onAction: _load)),
            if (sections == null && _error == null) const SliverToBoxAdapter(child: _MenuBones()),
            if (sections != null && sections.isEmpty) const SliverFillRemaining(hasScrollBody: false, child: Blank(art: 'chef', title: 'القائمة فارغة هسه', text: 'المحل دا يرتب أصنافه. ارجع بعد شوية.')),
            if (sections != null && sections.isNotEmpty) ...[
              SliverPersistentHeader(
                pinned: true,
                delegate: _Pinned(
                  height: _tabs,
                  child: Container(
                    decoration: BoxDecoration(color: c.bg, border: Border(bottom: BorderSide(color: c.line))),
                    child: SingleChildScrollView(
                      controller: _tabScroll,
                      scrollDirection: Axis.horizontal,
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
                      child: Row(children: [
                        for (final (i, s) in sections.indexed)
                          Pressable(
                            key: _tabKeys.putIfAbsent(i, GlobalKey.new),
                            onTap: () => _jump(i),
                            child: AnimatedContainer(
                              duration: const Duration(milliseconds: 220),
                              height: 40,
                              alignment: Alignment.center,
                              padding: const EdgeInsets.symmetric(horizontal: 16),
                              decoration: BoxDecoration(color: i == _section ? c.brand : c.brand.withValues(alpha: 0), borderRadius: BorderRadius.circular(13)),
                              child: Text(s.name, style: TextStyle(fontWeight: FontWeight.w600, color: i == _section ? Colors.white : c.muted)),
                            ),
                          ),
                      ]),
                    ),
                  ),
                ),
              ),
              for (final s in sections) ...[
                SliverToBoxAdapter(child: Container(height: _title, padding: const EdgeInsets.symmetric(horizontal: 20), alignment: AlignmentDirectional.bottomStart, child: Text(s.name, style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w700)))),
                SliverFixedExtentList.builder(itemExtent: _row, itemCount: s.items.length, itemBuilder: (_, i) => _ItemRow(s.items[i], open: _store.open, onOpen: _open, onSet: _set)),
              ],
              const SliverToBoxAdapter(child: SizedBox(height: 130)),
            ],
          ],
        ),
        Align(alignment: Alignment.bottomCenter, child: CartBar(key: _cartKey, visible: shop.cartStore?.id == _store.id)),
      ]),
    );
  }

  Future<void> _searchMenu(List<MenuSection> sections) async {
    final item = await sheet<Item>(context, (_) => _MenuSearch(sections), tall: true);
    if (item != null && mounted) _open(item);
  }
}

class _Pinned extends SliverPersistentHeaderDelegate {
  _Pinned({required this.height, required this.child});
  final double height;
  final Widget child;
  @override
  double get maxExtent => height;
  @override
  double get minExtent => height;
  @override
  Widget build(BuildContext context, double shrink, bool overlaps) => SizedBox.expand(child: child);
  @override
  bool shouldRebuild(_Pinned old) => true;
}

class _Info extends StatelessWidget {
  const _Info(this.store, {super.key});
  final Store store;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final s = store;
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 18, 20, 4),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Expanded(child: Text(s.name, style: const TextStyle(fontSize: 25, height: 1.3, fontWeight: FontWeight.w700))),
          Stars(s),
        ]),
        if (s.description != null) Padding(padding: const EdgeInsets.only(top: 2), child: Text(s.description!, style: TextStyle(color: c.muted, height: 1.6))),
        const SizedBox(height: 14),
        Panel(
          padding: const EdgeInsets.symmetric(vertical: 13),
          child: IntrinsicHeight(
            child: Row(children: [
              _figure(context, '${s.eta.$1} إلى ${s.eta.$2}', 'دقيقة'),
              VerticalDivider(color: c.line, width: 1),
              _figure(context, s.fee == 0 ? 'مجاني' : money(s.fee), 'التوصيل'),
              VerticalDivider(color: c.line, width: 1),
              _figure(context, money(s.minOrder), 'أقل طلب'),
            ]),
          ),
        ),
        if (s.offer case final offer?) ...[
          const SizedBox(height: 12),
          Panel(
            color: c.success.withValues(alpha: .12),
            border: false,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
            child: Row(children: [
              Art('ticket', size: 34, color: c.success),
              const SizedBox(width: 11),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('خصم ${offer.percent}% على الأكل', style: const TextStyle(fontWeight: FontWeight.w700)),
                  Text([if (offer.min > 0) 'للطلب بـ ${money(offer.min)} أو أكثر', if (offer.max > 0) 'لحد ${money(offer.max)}', 'ينخصم بالسلة بدون كود'].join('، '), style: TextStyle(color: c.muted, fontSize: 13)),
                ]),
              ),
            ]),
          ),
        ],
        const SizedBox(height: 12),
        Row(children: [
          Tag(s.open ? 'مفتوح' : closedText(s), icon: Icons.schedule_rounded, color: s.open ? c.success : c.danger),
          const SizedBox(width: 8),
          if (s.freeOver != null) Expanded(child: Align(alignment: AlignmentDirectional.centerStart, child: Tag('توصيل مجاني فوق ${money(s.freeOver!)}', icon: Icons.local_offer_rounded, color: c.brand))) else const Spacer(),
          Pressable(onTap: () => _more(context), child: Padding(padding: const EdgeInsets.all(6), child: Text('معلومات', style: TextStyle(color: c.brand, fontWeight: FontWeight.w600)))),
        ]),
      ]),
    );
  }

  Widget _figure(BuildContext context, String value, String label) => Expanded(
        child: Column(children: [
          Text(value, textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14.5)),
          Text(label, style: TextStyle(color: context.c.muted, fontSize: 12.5)),
        ]),
      );

  void _more(BuildContext context) => sheet<void>(
        context,
        (context) => ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(20, 10, 20, 24), children: [
          Text(store.name, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
          if (store.address != null) Padding(padding: const EdgeInsets.only(top: 6), child: Fact(Icons.location_on_outlined, store.address!)),
          const SizedBox(height: 14),
          if (store.hours != null)
            for (final (i, h) in store.hours!.indexed)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: DefaultTextStyle.merge(
                  style: TextStyle(fontWeight: i == DateTime.now().weekday % 7 ? FontWeight.w700 : FontWeight.w400),
                  child: Row(children: [Expanded(child: Text(weekdays[i])), Text(h == null ? 'مغلق' : '${clockOf('${(h as List)[0]}')} إلى ${clockOf('${h[1]}')}')]),
                ),
              )
          else
            const Text('مفتوح كل الأوقات'),
          if (store.phone != null) Padding(padding: const EdgeInsets.only(top: 16), child: QuietButton('اتصل بالمحل', icon: Icons.call_rounded, onTap: () => dial(context, store.phone!))),
        ]),
      );
}

class _ItemRow extends StatelessWidget {
  const _ItemRow(this.item, {required this.open, required this.onOpen, required this.onSet});
  final Item item;
  final bool open;
  final void Function(Item) onOpen;
  final void Function(Item, int, BuildContext) onSet;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final count = context.shop.countOf(item.id);
    return Pressable(
      scale: .985,
      label: '${item.name}، ${money(item.price)}',
      onTap: () => onOpen(item),
      child: Container(
        margin: const EdgeInsets.symmetric(horizontal: 20),
        padding: const EdgeInsets.symmetric(vertical: 11),
        decoration: BoxDecoration(border: Border(bottom: BorderSide(color: c.line))),
        child: Opacity(
          opacity: item.available ? 1 : .5,
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(item.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                Expanded(child: item.description == null ? const SizedBox() : Text(item.description!, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.muted, fontSize: 13, height: 1.45))),
                Row(children: [
                  Flexible(child: Text('${item.variants.isEmpty ? '' : 'يبدأ من '}${money(item.price)}', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: FontWeight.w700, color: c.brand))),
                  if (item.popular && MediaQuery.textScalerOf(context).scale(10) < 12) const Padding(padding: EdgeInsetsDirectional.only(start: 8), child: _Hot()),
                ]),
              ]),
            ),
            const SizedBox(width: 14),
            SizedBox(
              width: 118,
              child: Stack(clipBehavior: Clip.none, fit: StackFit.expand, children: [
                Photo(url: item.image, art: item.art, artSize: 84),
                if (!item.available)
                  const Center(child: Tag('خلص', color: Color(0xFF11183A), solid: true))
                else if (open)
                  PositionedDirectional(
                    bottom: 5,
                    end: 5,
                    child: Builder(
                      builder: (button) => item.hasChoices && count > 0
                          ? Pressable(
                              onTap: () => onOpen(item),
                              child: Container(width: 38, height: 38, alignment: Alignment.center, decoration: BoxDecoration(color: c.brand, shape: BoxShape.circle), child: Rolling('$count', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700))),
                            )
                          : QuantityStepper(value: item.hasChoices ? 0 : count, onChanged: (v) => onSet(item, v, button)),
                    ),
                  ),
              ]),
            ),
          ]),
        ),
      ),
    );
  }
}

class _Hot extends StatelessWidget {
  const _Hot();
  @override
  Widget build(BuildContext context) => Tag('مطلوب', icon: Icons.local_fire_department_rounded, color: context.c.goldInk);
}

/// A dish up close: size, extras, a note, how many.
class ItemSheet extends StatefulWidget {
  const ItemSheet({super.key, required this.item, required this.store});
  final Item item;
  final Store store;
  @override
  State<ItemSheet> createState() => _ItemSheetState();
}

class _ItemSheetState extends State<ItemSheet> {
  late Variant? _size = widget.item.variants.where((v) => v.available).firstOrNull;
  final _picked = <int>{};
  final _note = TextEditingController();
  int _count = 1;
  int? _missing;

  List<OptionGroup> get _groups => _size?.groups ?? widget.item.groups;
  int get _price => (_size?.price ?? widget.item.price) + [for (final g in _groups) for (final o in g.options) if (_picked.contains(o.id)) o.price].fold(0, (a, b) => a + b);

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  void _toggle(OptionGroup g, int id) {
    HapticFeedback.selectionClick();
    setState(() {
      _missing = null;
      final inGroup = {for (final o in g.options) o.id}.intersection(_picked);
      if (_picked.contains(id)) {
        if (g.min != 1 || g.max != 1) _picked.remove(id);
      } else if (g.max == 1) {
        _picked
          ..removeAll(inGroup)
          ..add(id);
      } else if (g.max > 0 && inGroup.length >= g.max) {
        toast(context, 'تكدر تختار ${g.max} بس من ${g.name}', bad: true);
      } else {
        _picked.add(id);
      }
    });
  }

  void _add() {
    for (final g in _groups) {
      if (g.options.where((o) => _picked.contains(o.id)).length < g.min) {
        setState(() => _missing = g.id);
        toast(context, 'اختار ${g.name} أول', bad: true);
        return;
      }
    }
    final item = widget.item;
    final options = [for (final g in _groups) for (final o in g.options) if (_picked.contains(o.id)) o];
    Navigator.pop(
      context,
      CartLine(
        productId: _size?.id ?? item.id,
        itemId: item.id,
        name: item.name,
        art: item.art,
        image: item.image,
        price: _price,
        quantity: _count,
        optionIds: [for (final o in options) o.id],
        choices: [?_size?.name, for (final o in options) o.name].join('، '),
        note: _note.text.trim(),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final item = widget.item;
    final can = item.available && widget.store.open;
    return Column(mainAxisSize: MainAxisSize.min, children: [
      Flexible(
        child: ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(20, 8, 20, 16), children: [
          SizedBox(height: 210, child: item.image != null ? Photo(url: item.image, art: item.art, radius: 24) : _Plate(item.art)),
          const SizedBox(height: 16),
          Text(item.name, style: const TextStyle(fontSize: 23, height: 1.35, fontWeight: FontWeight.w700)),
          if (item.description != null) Padding(padding: const EdgeInsets.only(top: 4), child: Text(item.description!, style: TextStyle(color: c.muted, height: 1.65))),
          if (item.variants.isNotEmpty) ...[
            const SizedBox(height: 18),
            const Text('الحجم', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
            const SizedBox(height: 10),
            Row(children: [
              for (final (i, v) in item.variants.indexed) ...[
                if (i > 0) const SizedBox(width: 10),
                Expanded(
                  child: Pressable(
                    haptic: true,
                    onTap: v.available ? () => setState(() {
                              _size = v;
                              _picked.clear();
                            }) : null,
                    child: AnimatedContainer(
                      duration: const Duration(milliseconds: 180),
                      padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 6),
                      decoration: BoxDecoration(color: v == _size ? c.brandSoft : c.surface, borderRadius: BorderRadius.circular(18), border: Border.all(color: v == _size ? c.brand : c.line, width: v == _size ? 1.8 : 1)),
                      child: Column(children: [
                        Text(v.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: FontWeight.w700, color: v.available ? c.ink : c.muted)),
                        Text(v.available ? money(v.price) : 'خلص', style: TextStyle(fontSize: 12.5, color: c.muted)),
                      ]),
                    ),
                  ),
                ),
              ],
            ]),
          ],
          for (final g in _groups) ...[
            const SizedBox(height: 20),
            Row(children: [
              Expanded(child: Text(g.name, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700))),
              Tag(g.min > 0 ? 'لازم تختار' : g.max > 0 ? 'لحد ${g.max}' : 'اختياري', color: _missing == g.id ? c.danger : g.min > 0 ? c.brand : null, solid: _missing == g.id),
            ]),
            const SizedBox(height: 4),
            for (final o in g.options)
              Pressable(
                scale: .99,
                onTap: () => _toggle(g, o.id),
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 11),
                  child: Row(children: [
                    _Tick(on: _picked.contains(o.id), round: g.max == 1),
                    const SizedBox(width: 12),
                    Expanded(child: Text(o.name, style: const TextStyle(fontWeight: FontWeight.w500))),
                    Text(o.price == 0 ? 'بدون زيادة' : '+${money(o.price)}', style: TextStyle(color: c.muted, fontSize: 13.5)),
                  ]),
                ),
              ),
          ],
          const SizedBox(height: 16),
          TextField(controller: _note, maxLength: 200, minLines: 1, maxLines: 3, decoration: const InputDecoration(hintText: 'ملاحظة للمطبخ، مثلاً: بدون بصل', counterText: '', prefixIcon: Icon(Icons.edit_note_rounded))),
        ]),
      ),
      Container(
        padding: EdgeInsets.fromLTRB(20, 12, 20, 14 + MediaQuery.paddingOf(context).bottom),
        decoration: BoxDecoration(color: c.surface, border: Border(top: BorderSide(color: c.line))),
        child: can
            ? Row(children: [
                QuantityStepper(value: _count, min: 1, size: 50, onChanged: (v) => setState(() => _count = v)),
                const SizedBox(width: 12),
                Expanded(child: MainButton('ضيف', trailing: money(_price * _count), onTap: _add)),
              ])
            : MainButton(item.available ? closedText(widget.store) : 'هذا الصنف خلص حالياً'),
      ),
    ]);
  }
}

/// The dish on a turning plate of light.
class _Plate extends StatelessWidget {
  const _Plate(this.art);
  final String art;
  @override
  Widget build(BuildContext context) => Center(
        child: TweenAnimationBuilder(
          tween: Tween(begin: context.still ? 1.0 : .6, end: 1.0),
          duration: const Duration(milliseconds: 620),
          curve: Curves.easeOutBack,
          builder: (_, v, child) => Transform.rotate(angle: (1 - v) * -.5, child: Transform.scale(scale: v, child: child)),
          child: Container(width: 200, height: 200, alignment: Alignment.center, decoration: BoxDecoration(color: context.c.sunken, shape: BoxShape.circle), child: Floating(by: 5, child: Art(art, size: 156))),
        ),
      );
}

class _Tick extends StatelessWidget {
  const _Tick({required this.on, required this.round});
  final bool on, round;
  @override
  Widget build(BuildContext context) => AnimatedContainer(
        duration: const Duration(milliseconds: 180),
        width: 25,
        height: 25,
        decoration: BoxDecoration(color: on ? context.c.brand : context.c.surface, borderRadius: BorderRadius.circular(round ? 25 : 8), border: Border.all(color: on ? context.c.brand : context.c.muted, width: 1.6)),
        child: AnimatedScale(scale: on ? 1 : 0, duration: const Duration(milliseconds: 220), curve: Curves.easeOutBack, child: const Icon(Icons.check_rounded, size: 18, color: Colors.white)),
      );
}

class _MenuSearch extends StatefulWidget {
  const _MenuSearch(this.sections);
  final List<MenuSection> sections;
  @override
  State<_MenuSearch> createState() => _MenuSearchState();
}

class _MenuSearchState extends State<_MenuSearch> {
  String _q = '';
  @override
  Widget build(BuildContext context) {
    final found = [for (final s in widget.sections) for (final i in s.items) if (plain('${i.name} ${i.description ?? ''}').contains(plain(_q))) i];
    return Column(children: [
      Padding(padding: const EdgeInsets.fromLTRB(20, 10, 20, 8), child: TextField(autofocus: true, onChanged: (v) => setState(() => _q = v), decoration: const InputDecoration(hintText: 'دور بالقائمة', prefixIcon: Icon(Icons.search_rounded)))),
      Expanded(
        child: found.isEmpty
            ? const Blank(art: 'search', title: 'ما لكينا هذا الصنف')
            : ListView(children: [
                for (final i in found)
                  ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 3),
                    leading: SizedBox.square(dimension: 54, child: Photo(url: i.image, art: i.art, artSize: 40, radius: 14)),
                    title: Text(i.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                    subtitle: Text(money(i.price), style: TextStyle(color: context.c.brand)),
                    onTap: () => Navigator.pop(context, i),
                  ),
              ]),
      ),
    ]);
  }
}

/// ا for أ and ه for ة, the way people type.
String plain(String s) => s.replaceAll(RegExp('[ًٌٍَُِّْـ]'), '').replaceAll(RegExp('[أإآ]'), 'ا').replaceAll('ة', 'ه').replaceAll('ى', 'ي').replaceAll('گ', 'ك').toLowerCase().trim();

class _MenuBones extends StatelessWidget {
  const _MenuBones();
  @override
  Widget build(BuildContext context) => Shimmer(
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(children: [
            for (var i = 0; i < 4; i++)
              const Padding(
                padding: EdgeInsets.only(bottom: 22),
                child: Row(children: [
                  Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Bone(width: 130, height: 18), SizedBox(height: 10), Bone(height: 13), SizedBox(height: 8), Bone(width: 80, height: 15)])),
                  SizedBox(width: 16),
                  Bone(width: 118, height: 104, radius: 18),
                ]),
              ),
          ]),
        ),
      );
}
