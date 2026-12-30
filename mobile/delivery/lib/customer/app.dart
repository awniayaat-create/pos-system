import 'dart:async';

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/config.dart';
import '../core/brand.dart';
import '../core/ride.dart';
import '../core/theme.dart';
import '../core/wide.dart';
import '../core/widgets.dart';
import 'account.dart';
import 'cart.dart';
import 'errand.dart';
import 'home.dart';
import 'orders.dart';
import 'search.dart';
import 'state.dart';

class CustomerApp extends StatelessWidget {
  const CustomerApp(this.shop, {super.key, this.opening = true});
  final Shop shop;
  final bool opening;
  @override
  Widget build(BuildContext context) => ShopScope(
        shop: shop,
        child: Builder(
          builder: (context) => MaterialApp(
            title: appName,
            debugShowCheckedModeBanner: false,
            scrollBehavior: const AnyPointer(),
            builder: (_, child) => Wide(name: appName, line: 'اللي تشتهيه يوصل لباب بيتك', child: child!),
            locale: const Locale('ar'),
            supportedLocales: const [Locale('ar')],
            localizationsDelegates: GlobalMaterialLocalizations.delegates,
            theme: appTheme(Brightness.light),
            darkTheme: appTheme(Brightness.dark),
            themeMode: context.shop.theme,
            home: _Start(opening: opening),
          ),
        ),
      );
}

/// The opening, the first-time pages, then the app: each fades into the next.
class _Start extends StatefulWidget {
  const _Start({required this.opening});
  final bool opening;
  @override
  State<_Start> createState() => _StartState();
}

class _StartState extends State<_Start> {
  late bool _opened = !widget.opening;

  @override
  void initState() {
    super.initState();
    final shop = context.readShop;
    // While the tower goes up, the home page is already on its way.
    unawaited(shop.loadMe().catchError((_) {}).whenComplete(shop.loadHome));
    unawaited(shop.loadOrders().catchError((_) {}));
  }

  @override
  Widget build(BuildContext context) => AnimatedSwitcher(
        duration: const Duration(milliseconds: 450),
        child: !_opened
            ? Opening(onDone: () => setState(() => _opened = true))
            : !context.shop.welcomed
                ? const Welcome()
                : const Shell(),
      );
}

class Welcome extends StatefulWidget {
  const Welcome({super.key});
  @override
  State<Welcome> createState() => _WelcomeState();
}

class _WelcomeState extends State<Welcome> {
  static const _pages = [
    ('burger', ['fries', 'soda', 'pizza'], 'كل مطاعم مدينتك بمكان واحد', 'شوف القائمة والأسعار ووقت التوصيل قبل ما تطلب.'),
    ('scooter', ['pin', 'house', 'clock'], 'تابع طلبك على الخريطة', 'من المطبخ لحد الباب، تعرف وين وصل السايق.'),
    ('package', ['basket', 'gift', 'medicine'], 'محتاج فزعة؟', 'السايق ياخذ غرضك ويوصله، أو يشتريلك من أي مكان.'),
  ];
  final _c = PageController();
  int _at = 0;

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  void _next() => _at == _pages.length - 1 ? context.readShop.setWelcomed() : _c.nextPage(duration: const Duration(milliseconds: 480), curve: Curves.easeInOutCubic);

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Scaffold(
      body: AnnotatedRegion(
        value: SystemUiOverlayStyle.light,
        child: Column(children: [
          Expanded(
            child: PageView.builder(
              controller: _c,
              itemCount: _pages.length,
              onPageChanged: (i) => setState(() => _at = i),
              itemBuilder: (_, i) {
                final (art, around, title, text) = _pages[i];
                return Column(children: [
                  Expanded(
                    flex: 6,
                    child: ClipPath(
                      clipper: const Sweep(depth: 30),
                      child: ColoredBox(
                        color: c.wall,
                        child: AnimatedBuilder(
                          animation: _c,
                          builder: (_, _) {
                            final s = _c.position.hasContentDimensions ? (_c.page ?? 0) - i : 0.0;
                            // The small ones drift faster than the big one.
                            return Stack(alignment: Alignment.center, children: [
                              const SizedBox.expand(),
                              for (final (k, a) in around.indexed)
                                Transform.translate(
                                  offset: Offset(const [-112.0, 116.0, -84.0][k] + s * (190 + k * 70), const [-96.0, -34.0, 104.0][k]),
                                  child: Transform.rotate(angle: s * .8, child: Floating(by: 5.0 + k * 3, child: Art.light(a, size: const [68.0, 62.0, 58.0][k]))),
                                ),
                              Transform.translate(offset: Offset(s * 60, 0), child: Transform.scale(scale: 1 - s.abs() * .3, child: Floating(child: Art.light(art, size: 186)))),
                            ]);
                          },
                        ),
                      ),
                    ),
                  ),
                  Expanded(
                    flex: 4,
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(32, 26, 32, 0),
                      child: Column(children: [
                        Text(title, textAlign: TextAlign.center, style: const TextStyle(fontSize: 26, height: 1.35, fontWeight: FontWeight.w700)),
                        const SizedBox(height: 10),
                        Text(text, textAlign: TextAlign.center, style: TextStyle(fontSize: 16, height: 1.65, color: c.muted)),
                      ]),
                    ),
                  ),
                ]);
              },
            ),
          ),
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            for (var i = 0; i < _pages.length; i++) AnimatedContainer(duration: const Duration(milliseconds: 260), margin: const EdgeInsets.symmetric(horizontal: 4), width: i == _at ? 26 : 8, height: 8, decoration: BoxDecoration(color: i == _at ? c.brand : c.line, borderRadius: BorderRadius.circular(8))),
          ]),
          Padding(
            padding: EdgeInsets.fromLTRB(24, 22, 24, 10 + MediaQuery.paddingOf(context).bottom),
            child: Column(children: [
              MainButton(_at == _pages.length - 1 ? 'ابدي' : 'التالي', onTap: _next),
              AnimatedOpacity(opacity: _at == _pages.length - 1 ? 0 : 1, duration: const Duration(milliseconds: 200), child: TextButton(onPressed: _at == _pages.length - 1 ? null : context.readShop.setWelcomed, child: const Text('تخطي'))),
            ]),
          ),
        ]),
      ),
    );
  }
}

class Shell extends StatefulWidget {
  const Shell({super.key});
  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> with WidgetsBindingObserver {
  int _tab = 0;
  final _seen = {0};
  final _search = GlobalKey<SearchPageState>();
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    // The home page's card follows the order that is on its way.
    _timer = Timer.periodic(const Duration(seconds: 15), (_) {
      final shop = context.readShop;
      if (shop.activeOrder != null && WidgetsBinding.instance.lifecycleState != AppLifecycleState.paused) shop.loadOrders().then((_) => _tell()).catchError((_) {});
    });
    _tell();
  }

  /// Says the newest notice over the page that is open, unless the order's own page is showing it already.
  Future<void> _tell() async {
    try {
      final n = await context.readShop.freshNotice();
      if (n == null || !mounted || !(ModalRoute.of(context)?.isCurrent ?? false)) return;
      HapticFeedback.mediumImpact();
      toast(context, '${n['title']}', icon: Icons.notifications_active_outlined);
    } on ApiError {
      // The next round tells it.
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      context.readShop
        ..loadHome()
        ..loadOrders().catchError((_) {});
      _tell();
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    super.dispose();
  }

  void _go(int i) {
    HapticFeedback.selectionClick();
    FocusScope.of(context).unfocus();
    setState(() {
      _tab = i;
      _seen.add(i);
    });
  }

  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final pages = [
      HomePage(onSearch: () {
        _go(1);
        WidgetsBinding.instance.addPostFrameCallback((_) => _search.currentState?.focus());
      }),
      SearchPage(key: _search),
      const ErrandPage(tab: true),
      OrdersPage(onShop: () => _go(0)),
      const AccountPage(),
    ];
    final bar = 66 + MediaQuery.paddingOf(context).bottom;
    final typing = MediaQuery.viewInsetsOf(context).bottom > 0;
    return PopScope(
      canPop: _tab == 0,
      onPopInvokedWithResult: (did, _) => did ? null : _go(0),
      child: AnnotatedRegion(
        value: _tab == 1 || _tab == 3 ? (Theme.of(context).brightness == Brightness.dark ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark) : SystemUiOverlayStyle.light,
        child: Scaffold(
          body: Stack(children: [
            for (var i = 0; i < pages.length; i++)
              if (_seen.contains(i))
                Positioned.fill(
                  child: IgnorePointer(
                    ignoring: i != _tab,
                    child: ExcludeSemantics(
                      excluding: i != _tab,
                      child: AnimatedOpacity(opacity: i == _tab ? 1 : 0, duration: Duration(milliseconds: context.still ? 0 : 220), curve: Curves.easeOut, child: TickerMode(enabled: i == _tab, child: pages[i])),
                    ),
                  ),
                ),
            if (!typing) Positioned(left: 0, right: 0, bottom: 0, child: CartBar(visible: _tab != 2 && _tab != 4, bottom: bar + 10)),
            if (!typing) Positioned(left: 0, right: 0, bottom: 0, child: _NavBar(tab: _tab, onTap: _go, errands: shop.errands, live: shop.activeOrder != null)),
          ]),
        ),
      ),
    );
  }
}

class _NavBar extends StatelessWidget {
  const _NavBar({required this.tab, required this.onTap, required this.errands, required this.live});
  final int tab;
  final ValueChanged<int> onTap;
  final bool errands, live;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    Widget item(int i, IconData off, IconData on, String label, {bool dot = false}) => Expanded(
          child: Semantics(
            selected: tab == i,
            child: Pressable(
              onTap: () => onTap(i),
              scale: .9,
              child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                Stack(clipBehavior: Clip.none, children: [
                  AnimatedSwitcher(duration: const Duration(milliseconds: 260), transitionBuilder: (child, a) => ScaleTransition(scale: Tween(begin: .6, end: 1.0).animate(CurvedAnimation(parent: a, curve: Curves.easeOutBack)), child: FadeTransition(opacity: a, child: child)), child: Icon(tab == i ? on : off, key: ValueKey(tab == i), size: 26, color: tab == i ? c.brand : c.muted)),
                  if (dot) PositionedDirectional(top: -1, end: -3, child: Pulse(size: 10, child: Container(width: 10, height: 10, decoration: BoxDecoration(color: c.gold, shape: BoxShape.circle, border: Border.all(color: c.surface, width: 1.5))))),
                ]),
                const SizedBox(height: 2),
                Text(label, style: TextStyle(fontSize: 11.5, height: 1.3, fontWeight: tab == i ? FontWeight.w700 : FontWeight.w500, color: tab == i ? c.brand : c.muted)),
              ]),
            ),
          ),
        );
    return Container(
      height: 66 + MediaQuery.paddingOf(context).bottom,
      padding: EdgeInsets.only(bottom: MediaQuery.paddingOf(context).bottom, left: 8, right: 8),
      decoration: BoxDecoration(color: c.surface, border: Border(top: BorderSide(color: c.line))),
      child: Row(children: [
        item(0, Icons.home_outlined, Icons.home_rounded, 'الرئيسية'),
        item(1, Icons.search_rounded, Icons.manage_search_rounded, 'بحث'),
        if (errands)
          Expanded(
            child: Semantics(
              selected: tab == 2,
              child: Pressable(
                label: 'الفزعة',
                onTap: () => onTap(2),
                scale: .9,
                child: OverflowBox(
                  maxHeight: 96,
                  alignment: Alignment.bottomCenter,
                  child: Column(mainAxisAlignment: MainAxisAlignment.end, children: [
                    AnimatedContainer(
                      duration: const Duration(milliseconds: 240),
                      width: 54,
                      height: 54,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(color: tab == 2 ? c.brandSoft : c.gold, borderRadius: BorderRadius.circular(19), border: Border.all(color: c.surface, width: 3)),
                      child: Art('scooter', size: 34, color: tab == 2 ? c.brand : const Color(0xFF141B3D)),
                    ),
                    Padding(padding: const EdgeInsets.only(bottom: 8, top: 1), child: Text('الفزعة', style: TextStyle(fontSize: 11.5, height: 1.3, fontWeight: FontWeight.w700, color: tab == 2 ? c.brand : c.muted))),
                  ]),
                ),
              ),
            ),
          ),
        item(3, Icons.receipt_long_outlined, Icons.receipt_long_rounded, 'طلباتي', dot: live),
        item(4, Icons.person_outline_rounded, Icons.person_rounded, 'حسابي'),
      ]),
    );
  }
}
