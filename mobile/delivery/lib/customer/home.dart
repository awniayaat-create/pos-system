import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../core/brand.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'addresses.dart';
import 'auth.dart';
import 'errand.dart';
import 'services.dart';
import 'state.dart';
import 'store_page.dart';
import 'tracking.dart';

/// Goes to a page with the platform's own movement.
Future<T?> go<T>(BuildContext context, Widget page) => Navigator.push<T>(context, MaterialPageRoute(builder: (_) => page));

enum StoreSort { near, rating, fast, free }

class HomePage extends StatefulWidget {
  const HomePage({super.key, required this.onSearch});
  final VoidCallback onSearch;
  @override
  State<HomePage> createState() => _HomePageState();
}

class _HomePageState extends State<HomePage> {
  String? _kind;
  String? _tag;
  StoreSort _sort = StoreSort.near;

  List<Store> _shown(List<Store> all) {
    final list = [for (final s in all) if ((_kind == null || s.kind == _kind) && (_tag == null || s.tags.contains(_tag)) && (_sort != StoreSort.free || s.freeOver != null || s.fee == 0)) s];
    int openFirst(Store a, Store b) => (b.open && b.reaches ? 1 : 0) - (a.open && a.reaches ? 1 : 0);
    if (_sort == StoreSort.rating) list.sort((a, b) => openFirst(a, b) != 0 ? openFirst(a, b) : (b.rating ?? 0).compareTo(a.rating ?? 0));
    if (_sort == StoreSort.fast) list.sort((a, b) => openFirst(a, b) != 0 ? openFirst(a, b) : a.eta.$2.compareTo(b.eta.$2));
    return list;
  }

  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final c = context.c;
    final stores = _shown(shop.stores);
    final kinds = [for (final k in storeKinds.entries) if (shop.stores.any((s) => s.kind == k.key)) k];
    final tags = {for (final s in shop.stores) if (_kind == null || s.kind == _kind) ...s.tags};
    final active = shop.activeOrder;
    final filtering = _kind != null || _tag != null;

    return RefreshIndicator(
      color: c.brand,
      edgeOffset: 130,
      onRefresh: () => Future.wait([shop.loadHome(), shop.loadOrders().catchError((_) {})]),
      child: CustomScrollView(
        key: const PageStorageKey('home'),
        physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
        slivers: [
          SliverPersistentHeader(pinned: true, delegate: _TopBar(top: MediaQuery.paddingOf(context).top, onSearch: widget.onSearch, address: shop.address)),
          if (!shop.loaded && shop.homeError == null) const SliverToBoxAdapter(child: _HomeBones()),
          if (!shop.loaded && shop.homeError != null)
            SliverFillRemaining(
              hasScrollBody: false,
              child: Blank(art: 'castle', title: 'ما وصلنا للخادم', text: shop.homeError!.message, action: 'حاول مرة ثانية', onAction: shop.loadHome),
            ),
          if (shop.loaded) ...[
            if (active != null) SliverToBoxAdapter(child: _ActiveOrder(active)),
            if (shop.banners.isNotEmpty) SliverToBoxAdapter(child: BannerCarousel(shop.banners)),
            SliverToBoxAdapter(
              child: SizedBox(
                height: 122 + 22 * (MediaQuery.textScalerOf(context).scale(1) - 1).clamp(0, 2),
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.fromLTRB(16, 18, 16, 0),
                  children: [
                    for (final (i, k) in kinds.indexed)
                      Rise(index: i, child: _Kind(label: k.value.$1, art: k.value.$2, on: _kind == k.key, onTap: () => setState(() {
                          _kind = _kind == k.key ? null : k.key;
                          _tag = null;
                        }))),
                    if (shop.errands) Rise(index: kinds.length, child: _Kind(label: 'فزعة', art: 'scooter', on: false, onTap: () => go(context, const ErrandPage()))),
                  ],
                ),
              ),
            ),
            if (!filtering && shop.services.isNotEmpty) const SliverToBoxAdapter(child: ServicesRow()),
            if (!filtering && shop.popular.isNotEmpty) ...[
              const SliverToBoxAdapter(child: Heading('الناس تطلب هسه')),
              SliverToBoxAdapter(
                child: SizedBox(
                  height: 202 + 80 * (MediaQuery.textScalerOf(context).scale(1) - 1).clamp(0, 2),
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    padding: const EdgeInsets.symmetric(horizontal: 20),
                    itemCount: shop.popular.length,
                    separatorBuilder: (_, _) => const SizedBox(width: 12),
                    itemBuilder: (_, i) => Rise(index: i, child: _PopularCard(shop.popular[i])),
                  ),
                ),
              ),
            ],
            SliverToBoxAdapter(child: Heading(_kind == null ? 'كل المحلات' : storeKinds[_kind]!.$1, action: filtering ? 'مسح التصفية' : null, onAction: () => setState(() => _kind = _tag = null))),
            SliverToBoxAdapter(
              child: SizedBox(
                height: 40,
                child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 20), children: [
                  _Chip(
                    {StoreSort.near: 'ترتيب', StoreSort.rating: 'الأعلى تقييم', StoreSort.fast: 'الأسرع', StoreSort.free: 'توصيل مجاني'}[_sort]!,
                    icon: Icons.tune_rounded,
                    on: _sort != StoreSort.near,
                    onTap: _pickSort,
                  ),
                  for (final t in tags) _Chip(t, on: _tag == t, onTap: () => setState(() => _tag = _tag == t ? null : t)),
                ]),
              ),
            ),
            if (stores.isEmpty)
              const SliverToBoxAdapter(child: Padding(padding: EdgeInsets.only(top: 30), child: Blank(art: 'store', title: 'ماكو محل بهذا الاختيار', text: 'جرب نوع ثاني أو امسح التصفية.')))
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(20, 16, 20, 130),
                sliver: SliverList.separated(
                  itemCount: stores.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 16),
                  itemBuilder: (_, i) => Rise(key: ValueKey('$_kind$_tag$_sort${stores[i].id}'), index: i, child: StoreCard(stores[i], from: 'home')),
                ),
              ),
          ],
        ],
      ),
    );
  }

  Future<void> _pickSort() async {
    final picked = await sheet<StoreSort>(
      context,
      (context) => Column(mainAxisSize: MainAxisSize.min, children: [
        for (final (s, label, icon) in const [
          (StoreSort.near, 'الأقرب إلك', Icons.near_me_rounded),
          (StoreSort.rating, 'الأعلى تقييم', Icons.star_rounded),
          (StoreSort.fast, 'الأسرع توصيل', Icons.bolt_rounded),
          (StoreSort.free, 'عنده توصيل مجاني', Icons.local_offer_rounded),
        ])
          ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 24),
            leading: Icon(icon, color: context.c.brand),
            title: Text(label, style: const TextStyle(fontWeight: FontWeight.w600)),
            trailing: s == _sort ? Icon(Icons.check_rounded, color: context.c.brand) : null,
            onTap: () => Navigator.pop(context, s),
          ),
        const SizedBox(height: 16),
      ]),
    );
    if (picked != null) setState(() => _sort = picked);
  }
}

/// The citadel wall: brand colour with battlements below. It keeps the search in reach while scrolling.
class _TopBar extends SliverPersistentHeaderDelegate {
  _TopBar({required this.top, required this.onSearch, required this.address});
  final double top;
  final VoidCallback onSearch;
  final Address? address;
  @override
  double get maxExtent => top + 142;
  @override
  double get minExtent => top + 78;

  @override
  Widget build(BuildContext context, double shrink, bool overlaps) {
    final c = context.c;
    final t = (shrink / (maxExtent - minExtent)).clamp(0.0, 1.0);
    return ClipPath(
      clipper: const Battlement(),
      child: ColoredBox(
        color: c.wall,
        child: Stack(children: [
          PositionedDirectional(
            top: top + 6 - 24 * t,
            start: 18,
            end: 18,
            child: Opacity(
              opacity: (1 - t * 1.8).clamp(0, 1),
              child: Row(children: [
                Expanded(
                  child: Pressable(
                    label: 'عنوان التوصيل',
                    onTap: () => pickAddress(context),
                    child: Row(children: [
                      const Art.light('pin', size: 30),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          Row(children: [
                            Text(address == null ? 'وين نوصلك؟' : 'التوصيل إلى ${address!.label}', style: const TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w700)),
                            const Icon(Icons.keyboard_arrow_down_rounded, color: Colors.white, size: 21),
                          ]),
                          Text(address?.full ?? 'اختار عنوانك حتى تشوف القريب منك', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Color(0xFFFBE3D9), fontSize: 12.5)),
                        ]),
                      ),
                    ]),
                  ),
                ),
                const QalaaMark(size: 40),
              ]),
            ),
          ),
          PositionedDirectional(
            bottom: 19,
            start: 16,
            end: 16,
            child: Pressable(
              onTap: onSearch,
              scale: .985,
              child: Container(
                height: 50,
                padding: const EdgeInsets.symmetric(horizontal: 15),
                decoration: BoxDecoration(color: c.surface, borderRadius: BorderRadius.circular(16)),
                child: Row(children: [
                  Icon(Icons.search_rounded, color: c.brand),
                  const SizedBox(width: 10),
                  Expanded(child: _RollingHint(style: TextStyle(color: c.muted, fontSize: 15))),
                ]),
              ),
            ),
          ),
        ]),
      ),
    );
  }

  @override
  bool shouldRebuild(_TopBar old) => old.address != address || old.top != top;
}

class _RollingHint extends StatefulWidget {
  const _RollingHint({required this.style});
  final TextStyle style;
  @override
  State<_RollingHint> createState() => _RollingHintState();
}

class _RollingHintState extends State<_RollingHint> {
  static const _hints = ['شنو مشتهي اليوم؟', 'برغر دبل؟', 'شاورما صاج؟', 'بيتزا للعائلة؟', 'بقلاوة ويا الچاي؟'];
  int _i = 0;
  late final _timer = Timer.periodic(const Duration(seconds: 3), (_) {
    if (mounted && !context.still) setState(() => _i = (_i + 1) % _hints.length);
  });
  @override
  void initState() {
    super.initState();
    _timer.isActive;
  }

  @override
  void dispose() {
    _timer.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Align(alignment: AlignmentDirectional.centerStart, child: Rolling(_hints[_i], style: widget.style));
}

class _Kind extends StatelessWidget {
  const _Kind({required this.label, required this.art, required this.on, required this.onTap});
  final String label, art;
  final bool on;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Pressable(
      onTap: onTap,
      haptic: true,
      scale: .92,
      child: SizedBox(
        width: 86,
        child: Column(children: [
          AnimatedContainer(
            duration: const Duration(milliseconds: 220),
            width: 70,
            height: 66,
            decoration: BoxDecoration(color: on ? c.brandSoft : c.surface, borderRadius: BorderRadius.circular(22), border: Border.all(color: on ? c.brand : c.line, width: on ? 2 : 1)),
            child: Center(child: AnimatedScale(scale: on ? 1.12 : 1, duration: const Duration(milliseconds: 260), curve: Curves.easeOutBack, child: Art(art, size: 38))),
          ),
          const SizedBox(height: 7),
          Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 13, fontWeight: on ? FontWeight.w700 : FontWeight.w500, color: on ? c.brand : c.ink)),
        ]),
      ),
    );
  }
}

class _Chip extends StatelessWidget {
  const _Chip(this.label, {required this.on, required this.onTap, this.icon});
  final String label;
  final bool on;
  final IconData? icon;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Padding(
      padding: const EdgeInsetsDirectional.only(end: 8),
      child: Pressable(
        onTap: onTap,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 180),
          padding: const EdgeInsets.symmetric(horizontal: 14),
          alignment: Alignment.center,
          decoration: BoxDecoration(color: on ? c.brand : c.surface, borderRadius: BorderRadius.circular(13), border: Border.all(color: on ? c.brand : c.line)),
          child: Row(children: [
            if (icon != null) ...[Icon(icon, size: 17, color: on ? Colors.white : c.ink), const SizedBox(width: 6)],
            Text(label, style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5, color: on ? Colors.white : c.ink)),
          ]),
        ),
      ),
    );
  }
}

/// Offers that turn by themselves; the drawing drifts against the card as it moves.
class BannerCarousel extends StatefulWidget {
  const BannerCarousel(this.banners, {super.key});
  final List<PromoBanner> banners;
  @override
  State<BannerCarousel> createState() => _BannerCarouselState();
}

class _BannerCarouselState extends State<BannerCarousel> {
  final _pages = PageController(viewportFraction: .9);
  Timer? _timer;
  int _at = 0;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 5), (_) {
      if (!_pages.hasClients || context.still || widget.banners.length < 2 || !TickerMode.valuesOf(context).enabled) return;
      _pages.animateToPage((_at + 1) % widget.banners.length, duration: const Duration(milliseconds: 650), curve: Curves.easeInOutCubic);
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    _pages.dispose();
    super.dispose();
  }

  void _open(PromoBanner b) {
    if (b.storeId case final id?) {
      final store = context.readShop.stores.where((s) => s.id == id).firstOrNull;
      if (store != null) go(context, StorePage(store: store, from: 'banner'));
    } else if (b.art == 'package') {
      go(context, const ErrandPage());
    }
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: 14),
        child: Column(children: [
          SizedBox(
            height: 150,
            child: PageView.builder(
              controller: _pages,
              itemCount: widget.banners.length,
              onPageChanged: (i) => setState(() => _at = i),
              itemBuilder: (_, i) {
                final b = widget.banners[i];
                return AnimatedBuilder(
                  animation: _pages,
                  builder: (context, _) {
                    final shift = _pages.position.hasContentDimensions ? (_pages.page ?? 0) - i : 0.0;
                    return Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 5),
                      child: Pressable(
                        label: b.title,
                        onTap: () => _open(b),
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(26),
                          child: ColoredBox(
                            color: b.color,
                            child: Stack(fit: StackFit.expand, children: [
                              if (b.image != null) Image.network(b.image!, fit: BoxFit.cover, errorBuilder: (_, _, _) => const SizedBox()),
                              if (b.image == null) CustomPaint(painter: _Courses(Colors.white.withValues(alpha: .055))),
                              if (b.image == null && b.art != null)
                                PositionedDirectional(
                                  end: 10 + shift * 70,
                                  top: 8,
                                  bottom: 8,
                                  child: Transform.rotate(angle: shift * .25, child: Art.light(b.art!, size: 118)),
                                ),
                              if (b.image == null)
                                PositionedDirectional(
                                  start: 20,
                                  end: 142,
                                  top: 0,
                                  bottom: 0,
                                  child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.start, children: [
                                    Text(b.title, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 21, height: 1.3, fontWeight: FontWeight.w700)),
                                    if (b.subtitle != null) Padding(padding: const EdgeInsets.only(top: 5), child: Text(b.subtitle!, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: Colors.white.withValues(alpha: .88), fontSize: 13.5))),
                                  ]),
                                ),
                            ]),
                          ),
                        ),
                      ),
                    );
                  },
                );
              },
            ),
          ),
          const SizedBox(height: 10),
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            for (var i = 0; i < widget.banners.length; i++)
              AnimatedContainer(
                duration: const Duration(milliseconds: 260),
                margin: const EdgeInsets.symmetric(horizontal: 3),
                width: i == _at ? 20 : 7,
                height: 7,
                decoration: BoxDecoration(color: i == _at ? context.c.brand : context.c.line, borderRadius: BorderRadius.circular(7)),
              ),
          ]),
        ]),
      );
}

/// Faint brick courses, for large coloured surfaces.
class _Courses extends CustomPainter {
  _Courses(this.color);
  final Color color;
  @override
  void paint(Canvas canvas, Size size) {
    final p = Paint()..color = color;
    const w = 58.0, h = 25.0, gap = 5.0;
    for (var row = 0; row * h < size.height; row++) {
      for (var x = row.isEven ? 0.0 : -w / 2; x < size.width; x += w) {
        canvas.drawRRect(RRect.fromRectAndRadius(Rect.fromLTWH(x, row * h, w - gap, h - gap), const Radius.circular(4)), p);
      }
    }
  }

  @override
  bool shouldRepaint(_Courses old) => old.color != color;
}

/// A store's front: its photo, or its colour laid in brick courses with its drawing.
class StoreFront extends StatelessWidget {
  const StoreFront(this.store, {super.key, this.artSize = 72});
  final Store store;
  final double artSize;
  @override
  Widget build(BuildContext context) => Stack(fit: StackFit.expand, children: [
        ColoredBox(color: store.color),
        CustomPaint(painter: _Courses(Colors.white.withValues(alpha: .07))),
        if (store.cover == null)
          Center(child: Art.light(store.art, size: artSize))
        else
          Image.network(store.cover!, fit: BoxFit.cover, errorBuilder: (_, _, _) => Center(child: Art.light(store.art, size: artSize))),
      ]);
}

class StoreCard extends StatelessWidget {
  const StoreCard(this.store, {super.key, required this.from});
  final Store store;

  /// Where the card stands, so its front can fly to the page.
  final String from;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final s = store;
    final off = !s.open || !s.reaches;
    return Pressable(
      label: s.name,
      onTap: () => go(context, StorePage(store: s, from: from)),
      child: Container(
        decoration: BoxDecoration(color: c.surface, borderRadius: BorderRadius.circular(24), border: Border.all(color: c.line)),
        clipBehavior: Clip.antiAlias,
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          SizedBox(
            height: 128,
            child: Stack(fit: StackFit.expand, children: [
              Hero(
                tag: 'store-$from-${s.id}',
                child: Material(type: MaterialType.transparency, child: ColorFiltered(colorFilter: off ? const ColorFilter.matrix([.33, .33, .33, 0, 0, .33, .33, .33, 0, 0, .33, .33, .33, 0, 0, 0, 0, 0, 1, 0]) : const ColorFilter.mode(Colors.transparent, BlendMode.dst), child: StoreFront(s))),
              ),
              if (off)
                Center(
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                    decoration: BoxDecoration(color: const Color(0xDD2B1B17), borderRadius: BorderRadius.circular(14)),
                    child: Text(closedText(s), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700)),
                  ),
                ),
              if (!off && s.freeOver != null) PositionedDirectional(top: 12, start: 12, child: Tag('مجاني فوق ${money(s.freeOver!)}', icon: Icons.delivery_dining_rounded, color: c.success, solid: true)),
              PositionedDirectional(top: 8, end: 8, child: FavoriteButton(s.id)),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 14),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Expanded(child: Text(s.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 17.5, fontWeight: FontWeight.w700))),
                Stars(s),
              ]),
              Text(s.tags.join('، '), maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.muted, fontSize: 13.5)),
              const SizedBox(height: 10),
              Wrap(spacing: 14, runSpacing: 4, children: [
                Fact(Icons.schedule_rounded, '${s.eta.$1} إلى ${s.eta.$2} دقيقة'),
                Fact(Icons.delivery_dining_rounded, s.fee == 0 ? 'توصيل مجاني' : money(s.fee)),
                if (s.distanceKm != null) Fact(Icons.near_me_outlined, '${s.distanceKm} كم'),
              ]),
            ]),
          ),
        ]),
      ),
    );
  }
}

String closedText(Store s) => !s.reaches && s.open
    ? 'ما يوصل لعنوانك'
    : s.paused
        ? 'مشغول${s.opensAt == null ? '' : '، يرجع ${clockOf(s.opensAt!)}'}'
        : s.opensAt == null
            ? 'مغلق هسه'
            : 'يفتح ${clockOf(s.opensAt!)}';

class Fact extends StatelessWidget {
  const Fact(this.icon, this.text, {super.key});
  final IconData icon;
  final String text;
  @override
  Widget build(BuildContext context) => Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(icon, size: 17, color: context.c.brand),
        const SizedBox(width: 5),
        Text(text, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500)),
      ]);
}

class Stars extends StatelessWidget {
  const Stars(this.store, {super.key});
  final Store store;
  @override
  Widget build(BuildContext context) => store.rating == null
      ? Tag('جديد', color: context.c.success)
      : Row(mainAxisSize: MainAxisSize.min, children: [
          Icon(Icons.star_rounded, size: 19, color: context.c.gold),
          const SizedBox(width: 2),
          Text('${store.rating}', style: const TextStyle(fontWeight: FontWeight.w700)),
          Text(' (${store.ratingCount})', style: TextStyle(color: context.c.muted, fontSize: 12.5)),
        ]);
}

class FavoriteButton extends StatelessWidget {
  const FavoriteButton(this.store, {super.key});
  final int store;
  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final on = shop.favorites.contains(store);
    return Pressable(
      label: on ? 'شيل من المفضلة' : 'ضيف للمفضلة',
      scale: .8,
      haptic: true,
      onTap: () async {
        if (!shop.signedIn && !await needAccount(context)) return;
        try {
          await shop.toggleFavorite(store);
        } catch (e) {
          if (context.mounted) toast(context, '$e', bad: true);
        }
      },
      child: Container(
        width: 42,
        height: 42,
        decoration: BoxDecoration(color: context.c.surface, shape: BoxShape.circle),
        child: AnimatedSwitcher(
          duration: const Duration(milliseconds: 320),
          transitionBuilder: (child, a) => ScaleTransition(scale: CurvedAnimation(parent: a, curve: Curves.elasticOut, reverseCurve: Curves.easeIn), child: child),
          child: Icon(on ? Icons.favorite_rounded : Icons.favorite_border_rounded, key: ValueKey(on), color: on ? context.c.danger : context.c.ink, size: 22),
        ),
      ),
    );
  }
}

class _PopularCard extends StatelessWidget {
  const _PopularCard(this.item);
  final Item item;
  @override
  Widget build(BuildContext context) => Pressable(
        label: '${item.name}، ${item.storeName}',
        onTap: () {
          final store = context.readShop.stores.where((s) => s.id == item.storeId).firstOrNull;
          if (store != null) go(context, StorePage(store: store, from: 'popular${item.id}', openItem: item.id));
        },
        child: Container(
          width: 148,
          padding: const EdgeInsets.all(8),
          decoration: BoxDecoration(color: context.c.surface, borderRadius: BorderRadius.circular(22), border: Border.all(color: context.c.line)),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            SizedBox(height: 104, width: double.infinity, child: Photo(url: item.image, art: item.art, artSize: 80, radius: 16)),
            Padding(
              padding: const EdgeInsets.fromLTRB(5, 8, 5, 0),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(item.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700)),
                Text(item.storeName, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 12, color: context.c.muted)),
                const SizedBox(height: 4),
                Text(money(item.price), style: TextStyle(fontWeight: FontWeight.w700, color: context.c.brand)),
              ]),
            ),
          ]),
        ),
      );
}

/// The order on its way, first thing on the page.
class _ActiveOrder extends StatelessWidget {
  const _ActiveOrder(this.order);
  final Order order;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
        child: Rise(
          child: Pressable(
            onTap: () => go(context, TrackingPage(order: order)),
            child: Panel(
              color: context.c.brandSoft,
              border: false,
              padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
              child: Row(children: [
                Pulse(size: 48, child: Art(order.stage == Stage.out ? 'scooter' : order.storeArt, size: 46)),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(order.title, style: const TextStyle(fontWeight: FontWeight.w700)),
                    Text(order.arrivesAt == null ? order.storeName : '${order.storeName}، يوصل تقريباً ${clock(order.arrivesAt!)}', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(fontSize: 13, color: context.c.muted)),
                  ]),
                ),
                Icon(Icons.chevron_right_rounded, color: context.c.brand),
              ]),
            ),
          ),
        ),
      );
}

class _HomeBones extends StatelessWidget {
  const _HomeBones();
  @override
  Widget build(BuildContext context) => Shimmer(
        child: Padding(
          padding: const EdgeInsets.all(20),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Bone(height: 146, radius: 26),
            const SizedBox(height: 24),
            Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [for (var i = 0; i < 4; i++) const Bone(width: 70, height: 66, radius: 22)]),
            const SizedBox(height: 30),
            const Bone(width: 150, height: 22),
            for (var i = 0; i < 2; i++) ...[const SizedBox(height: 18), const Bone(height: 128, radius: 24), const SizedBox(height: 12), const Bone(width: 190, height: 18), const SizedBox(height: 8), const Bone(width: 120, height: 14)],
          ]),
        ),
      );
}
