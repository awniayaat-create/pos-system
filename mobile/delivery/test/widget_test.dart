import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:qalaa/core/api.dart';
import 'package:qalaa/core/bell.dart';
import 'package:qalaa/core/format.dart';
import 'package:qalaa/core/models.dart';
import 'package:qalaa/core/ride.dart';
import 'package:qalaa/core/theme.dart';
import 'package:qalaa/core/widgets.dart';
import 'package:qalaa/customer/app.dart';
import 'package:qalaa/customer/help.dart';
import 'package:qalaa/customer/home.dart';
import 'package:qalaa/customer/invite.dart';
import 'package:qalaa/customer/jobs.dart';
import 'package:qalaa/customer/join.dart';
import 'package:qalaa/customer/notices.dart';
import 'package:qalaa/customer/points.dart';
import 'package:qalaa/customer/problem.dart';
import 'package:qalaa/customer/repeats.dart';
import 'package:qalaa/customer/wheel.dart';
import 'package:qalaa/customer/state.dart';
import 'package:qalaa/customer/tracking.dart';
import 'package:qalaa/demo/demo.dart';
import 'package:qalaa/partner/app.dart';
import 'package:qalaa/partner/state.dart';
import 'package:shared_preferences/shared_preferences.dart';

class Silent extends Bell {
  @override
  Future<void> ring() async {}
}

/// Answers from a function, and remembers what was asked.
class Fake implements Transport {
  Fake(this.answer);
  final ({int status, Json body}) Function(String method, String path, Json? body) answer;
  final asked = <(String, String, Json?)>[];
  @override
  Future<({int status, Json body})> send(String method, String path, {Json? body, String? token, Upload? file}) async {
    asked.add((method, path, body));
    return answer(method, path, body);
  }
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  // The app's own letters, so the pages measure as on a phone.
  setUpAll(() async {
    final plex = FontLoader('Plex');
    for (final w in const ['Regular', 'Medium', 'SemiBold', 'Bold']) {
      plex.addFont(rootBundle.load('assets/fonts/IBMPlexSansArabic-$w.ttf'));
    }
    await plex.load();
  });
  var clockNow = DateTime(2026, 5, 1, 12);
  DemoServer server() => DemoServer(now: () => clockNow, delay: Duration.zero);
  Future<Shop> shop([Transport? transport, Map<String, Object> saved = const {}]) async {
    SharedPreferences.setMockInitialValues(saved);
    return Shop(Api(transport ?? server()), await SharedPreferences.getInstance());
  }

  setUp(() => clockNow = DateTime(2026, 5, 1, 12));

  group('words and numbers', () {
    test('money, counts and phone digits', () {
      expect(money(1250500), '1,250,500 د.ع');
      expect(money(0, unit: false), '0');
      expect(itemsCount(2), 'صنفين');
      expect(itemsCount(5), '5 أصناف');
      expect(itemsCount(14), '14 صنف');
      expect(latinDigits('٠٧٧٠ ١٢٣'), '0770123');
      expect(clockOf('18:30'), '6:30 م');
    });

    test('the bell is a WAV file', () {
      final wav = bellWav();
      expect(String.fromCharCodes(wav.sublist(0, 4)), 'RIFF');
      expect(wav.length, greaterThan(20000));
    });
  });

  group('cart', () {
    test('joins the same choice, keeps another apart, and one store only', () async {
      final s = await shop();
      await s.loadHome();
      final burger = s.stores.firstWhere((x) => x.id == 1), pizza = s.stores.firstWhere((x) => x.id == 2);
      final (_, menu) = await s.menu(1);
      final cola = menu.last.items.last;
      s
        ..setItemQuantity(burger, cola, 1)
        ..setItemQuantity(burger, cola, 3);
      expect(s.lines, hasLength(1));
      expect(s.subtotal, cola.price * 3);

      final (_, other) = await s.menu(2);
      s.setItemQuantity(pizza, other.last.items.first, 1);
      expect(s.cartStore!.id, 2);
      expect(s.pieces, 1);
    });

    test('comes back after the app closes', () async {
      final a = await shop();
      await a.loadHome();
      final (store, menu) = await a.menu(1);
      a.setItemQuantity(store, menu.last.items.first, 2);
      final b = Shop(Api(server()), a.prefs);
      expect(b.pieces, 2);
      expect(b.cartStore!.name, store.name);
    });

    test('a lost answer is asked again with the same key, a changed cart with a new one', () async {
      var fail = true;
      final keys = <Object?>[];
      final demo = server();
      final s = await shop(_Through((method, path, body, pass) async {
        if (path.endsWith('/orders') && method == 'POST') {
          keys.add(body!['key']);
          if (fail) throw Exception('connection lost');
        }
        return pass(demo);
      }), {'token': 'x'});
      final (store, menu) = await s.menu(1);
      s.setItemQuantity(store, menu.last.items.first, 3);
      Future<void> send() => s.placeOrder(pickup: true, total: s.subtotal);
      await expectLater(send(), throwsA(isA<ApiError>().having((e) => e.offline, 'offline', true)));
      expect(s.pieces, 3, reason: 'the cart stays until the order is in');
      await expectLater(send(), throwsA(isA<ApiError>()));
      expect(keys[0], keys[1]);
      s.setQuantity(s.lines.first, 4);
      fail = false;
      await send();
      expect(keys[2], isNot(keys[0]));
      expect(s.pieces, 0);
    });
  });

  test('a code of their own lowers the delivery once, and an older server shows no services', () async {
    final s = await shop(null, {'token': 'demo'});
    await s.loadHome();
    await s.loadMe();
    await s.points();
    for (var i = 0; i < 3 && s.codes.isEmpty; i++) {
      final spin = await s.spin();
      if ((spin['spin'] as Json)['kind'] != 'code') break;
    }
    expect(s.codes.length, lessThan(2)); // one turn a day, however often it is asked
    final old = await shop(Fake((_, _, _) => (status: 200, body: {'stores': [], 'banners': [], 'popular': [], 'tags': [], 'config': {'center': [35.4, 44.3]}})));
    await old.loadHome();
    expect(old.loaded, isTrue);
    expect(old.services, isEmpty);
    expect(dateOf('2026-05-07'), contains('7/5/2026'));
  });

  test('a token the server forgot signs the person out', () async {
    final s = await shop(Fake((_, _, _) => (status: 401, body: {'message': 'no'})), {'token': 'old'});
    expect(s.signedIn, isTrue);
    await expectLater(s.loadMe(), throwsA(isA<ApiError>()));
    expect(s.signedIn, isFalse);
    expect(s.prefs.getString('token'), isNull);
  });

  test('the demo order goes through every stage and can be ordered again', () async {
    final s = await shop();
    await s.signIn('register', {'name': 'علي', 'phone': '07701234567', 'password': 'secret1'});
    await s.saveAddress(null, {'label': 'البيت', 'details': 'دار 8', 'lat': 35.459, 'lng': 44.384});
    final (store, menu) = await s.menu(1);
    s.setItemQuantity(store, menu.last.items.first, 2);
    s.setCode('wameed');
    final q = await s.quote();
    expect(q.fee, 0);
    expect(q.fullFee, 1000);
    var o = await s.placeOrder(pickup: false, total: q.total);
    final seen = <String>{};
    for (var i = 0; i < 12; i++) {
      seen.add((await s.order(o.uuid)).stage.name);
      clockNow = clockNow.add(const Duration(seconds: 9));
    }
    expect(seen, {'placed', 'cooking', 'ready', 'out', 'delivered'});
    o = await s.order(o.uuid);
    expect(await s.reorder(o), 0);
    expect(s.pieces, 2);
  });

  Future<void> settle(WidgetTester t, [int times = 12]) async {
    for (var i = 0; i < times; i++) {
      await t.pump(const Duration(milliseconds: 120));
    }
  }

  void phone(WidgetTester t, {double text = 1}) {
    t.view
      ..physicalSize = const Size(360, 720)
      ..devicePixelRatio = 1;
    t.platformDispatcher.textScaleFactorTestValue = text;
    addTearDown(t.view.reset);
    addTearDown(t.platformDispatcher.clearAllTestValues);
  }

  for (final (scale, dark) in [(1.0, false), (1.3, true)]) {
    testWidgets('customer: browse, choose, cart (text ×$scale)', (t) async {
      phone(t, text: scale);
      final s = (await t.runAsync(() async {
        final s = await shop(null, {'welcomed': true, 'theme': dark ? 'dark' : 'light'});
        await s.loadHome();
        return s;
      }))!;
      await t.pumpWidget(CustomerApp(s, opening: false));
      await settle(t);
      await t.scrollUntilVisible(find.widgetWithText(StoreCard, 'شاورما بغداد'), 300, scrollable: find.byType(Scrollable).first);
      await settle(t);
      await t.tap(find.widgetWithText(StoreCard, 'شاورما بغداد'));
      await settle(t, 16);
      expect(find.text('أقل طلب'), findsOneWidget);
      final (store, menu) = (await t.runAsync(() => s.menu(3)))!;
      s
        ..codes = [{'code': 'QWON2345', 'title': 'توصيل مجاني'}]
        ..setItemQuantity(store, menu.first.items.first, 2);
      await settle(t);
      await t.tap(find.text('شوف السلة'));
      await settle(t, 16);
      expect(find.text('المجموع'), findsOneWidget);
      expect(find.text('كمل الطلب'), findsOneWidget);
      await t.scrollUntilVisible(find.text('طبق توصيل مجاني'), 100, scrollable: find.byType(Scrollable).last);
      await t.tap(find.text('طبق توصيل مجاني'));
      await settle(t);
      expect(s.code, 'QWON2345'); // one tap on a code they won
      expect(t.takeException(), isNull);
      await t.pumpWidget(const SizedBox());
      await settle(t, 40);
    });

    testWidgets('services: the wheel, points, jobs, joining (text ×$scale)', (t) async {
      phone(t, text: scale);
      final s = (await t.runAsync(() async {
        final s = await shop(null, {'welcomed': true, 'token': 'demo', 'theme': dark ? 'dark' : 'light'});
        await s.loadHome();
        await s.loadMe();
        return s;
      }))!;
      expect(s.services, {'jobs', 'join', 'wheel', 'points', 'invite', 'repeat'});
      await t.pumpWidget(CustomerApp(s, opening: false));
      await settle(t);
      Future<void> open(String label, Type page) async {
        await t.scrollUntilVisible(find.text(label), 200, scrollable: find.byType(Scrollable).first);
        await settle(t);
        await t.tap(find.text(label));
        await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 20)));
        await settle(t, 16);
        expect(find.byType(page), findsOneWidget);
        expect(t.takeException(), isNull);
      }

      Future<void> back() async {
        await t.tap(find.byType(BackButton).last);
        await settle(t, 16);
      }

      await open('عجلة الحظ', WheelPage);
      await t.tap(find.text('لف العجلة'));
      await settle(t, 80);
      expect(find.textContaining('مبروك'), findsOneWidget);
      await t.tap(find.text('تمام'));
      await settle(t, 16);
      expect(find.text('لف العجلة'), findsNothing);
      expect(find.textContaining('ربحت اليوم'), findsOneWidget);
      await back();

      await open('نقاطي', PointsPage);
      expect(find.textContaining('نقطة برصيدك'), findsOneWidget);
      await back();

      await open('باحثون عن العمل', JobsPage);
      await t.tap(find.text('كهربائي').last);
      await settle(t, 16);
      expect(find.text('اتصل'), findsOneWidget);
      await t.tapAt(const Offset(180, 20));
      await settle(t, 16);
      await t.tap(find.text('اعرض شغلك هنا'));
      await settle(t, 16);
      await t.tap(find.text('أرسل الملف'));
      await settle(t, 8);
      expect(find.text('اختار مهنتك'), findsWidgets); // it says what is missing, in place
      await back();
      await back();

      await open('انضم معنا', JoinPage);
      await t.tap(find.text('مطعم أو محل'));
      await settle(t);
      expect(find.text('اسم المحل'), findsOneWidget);
      expect(t.takeException(), isNull);
      await t.pumpWidget(const SizedBox());
      await settle(t, 40);
    });

    testWidgets('care: a problem, a weekly order, notices, inviting, help (text ×$scale)', (t) async {
      phone(t, text: scale);
      late Order order;
      final today = DateTime.now();
      clockNow = DateTime(today.year, today.month, today.day, 12);
      final s = (await t.runAsync(() async {
        final s = await shop(null, {'welcomed': true, 'token': 'demo', 'theme': dark ? 'dark' : 'light'});
        await s.loadHome();
        await s.loadMe();
        await s.saveAddress(null, {'label': 'البيت', 'details': 'دار 8', 'lat': 35.459, 'lng': 44.384});
        final (store, menu) = await s.menu(1);
        s.setItemQuantity(store, menu.last.items.first, 4);
        final q = await s.quote();
        expect(q.discount, greaterThan(0)); // the store's own offer
        expect(q.total, q.subtotal - q.discount + q.fee);
        order = await s.placeOrder(pickup: false, total: q.total);
        clockNow = clockNow.add(const Duration(minutes: 3));
        order = await s.order(order.uuid);
        return s;
      }))!;
      Future<void> work() async {
        await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 30)));
        await settle(t, 16);
        expect(t.takeException(), isNull);
      }

      Future<void> show(Widget page) async {
        await t.pumpWidget(ShopScope(shop: s, child: MaterialApp(theme: appTheme(dark ? Brightness.dark : Brightness.light), builder: (_, child) => Directionality(textDirection: TextDirection.rtl, child: child!), home: page)));
        await work();
      }

      await show(TrackingPage(order: order));
      await t.scrollUntilVisible(find.text('عندي مشكلة'), 200, scrollable: find.byType(Scrollable).first);
      await t.ensureVisible(find.text('عندي مشكلة'));
      await settle(t);
      await t.tap(find.text('عندي مشكلة'));
      await work();
      await t.tap(find.text('ناقص شي'));
      await settle(t);
      await t.tap(find.text('أرسل'));
      await work();
      expect(find.byType(ProblemPage), findsNothing);
      expect(find.text('وصلتنا'), findsOneWidget);
      clockNow = clockNow.add(const Duration(minutes: 1));
      order = (await t.runAsync(() => s.order(order.uuid)))!;
      await t.pumpWidget(const SizedBox());
      await settle(t, 40);
      await show(TrackingPage(order: order));
      await t.scrollUntilVisible(find.text('جاوبناك'), 200, scrollable: find.byType(Scrollable).first);

      await t.pumpWidget(const SizedBox());
      await show(RepeatPage(order));
      await t.tap(find.text('السبت'));
      await settle(t);
      await t.tap(find.textContaining('كرره كل السبت'));
      await work();
      expect(find.byType(RepeatsPage), findsOneWidget);
      expect(find.textContaining('الجاي: '), findsOneWidget);

      await t.pumpWidget(const SizedBox());
      await show(const NoticesPage());
      expect(find.text('جاوبنا على مشكلتك'), findsOneWidget);
      expect(s.unread, 0);

      await t.pumpWidget(const SizedBox());
      await show(const InvitePage());
      expect(find.text('H7KQ2M'), findsOneWidget);

      await t.pumpWidget(const SizedBox());
      await show(const HelpPage());
      await t.enterText(find.byType(TextField), 'الغي الطلب'); // found without its hamza
      await settle(t);
      expect(find.text('شلون ألغي الطلب؟'), findsOneWidget);
      expect(find.text('شنو الفزعة؟'), findsNothing);
      expect(t.takeException(), isNull);
      await t.pumpWidget(const SizedBox());
      await settle(t, 60);
    });

    testWidgets('partners: a restaurant accepts, a driver delivers (text ×$scale)', (t) async {
      phone(t, text: scale);
      for (final role in ['cashier', 'driver']) {
        final work = (await t.runAsync(() async {
          SharedPreferences.setMockInitialValues({'theme': dark ? 'dark' : 'light'});
          final w = Work(Api(server()..role = role), await SharedPreferences.getInstance(), bell: Silent());
          await w.signIn('a@b.c', 'x');
          await w.refresh();
          if (role == 'driver') await w.setOnline(true);
          return w;
        }))!;
        await t.pumpWidget(PartnerApp(work, key: ValueKey(role), opening: false));
        await settle(t);
        if (role == 'cashier') {
          await t.tap(find.text('اقبل الطلب').first);
          await settle(t);
          await t.tap(find.text('20'));
          await settle(t);
          expect(find.text('ماكو طلب جديد'), findsOneWidget);
        } else {
          await t.ensureVisible(find.text('خذ الطلب').first);
          await settle(t, 3);
          await t.tap(find.text('خذ الطلب').first);
          await settle(t, 16);
          expect(find.textContaining('توصيلة'), findsWidgets);
          await t.drag(find.byIcon(Icons.keyboard_double_arrow_left_rounded), const Offset(-320, 0));
          await settle(t, 20);
          expect(work.stats['delivered'], 1);
        }
        expect(t.takeException(), isNull);
        await t.pumpWidget(const SizedBox());
        await settle(t, 40);
        work.dispose();
      }
    });
  }

  for (final (dark, scale) in const [(false, 1.0), (true, 1.35)]) {
    testWidgets('a new seller fills in the store and asks to open (${dark ? 'dark' : 'light'} ×$scale)', (t) async {
      phone(t, text: scale);
      clockNow = DateTime(2026, 5, 1, 12);
      final work = (await t.runAsync(() async {
        SharedPreferences.setMockInitialValues({'theme': dark ? 'dark' : 'light'});
        final w = Work(Api(server()..role = 'seller'), await SharedPreferences.getInstance(), bell: Silent());
        await w.activate('٠٧٧٠١٢٣٤٥٦٧', '12345678', 'secret-1');
        await w.refresh();
        return w;
      }))!;
      await t.pumpWidget(PartnerApp(work, opening: false));
      await settle(t);
      Future<void> reveal(Finder f) async {
        for (final by in [-300.0, 300.0]) {
          for (var i = 0; i < 8 && f.evaluate().isEmpty; i++) {
            await t.drag(find.byType(ListView).last, Offset(0, by));
            await settle(t, 3);
          }
        }
        expect(f, findsWidgets);
      }

      Future<void> tap(Finder f) async {
        await reveal(f);
        await t.ensureVisible(f.first);
        await settle(t, 3);
        await t.tap(f.first);
        await settle(t);
        expect(t.takeException(), isNull);
      }

      expect(find.text('يستقبل'), findsNothing); // closed until the management opens it
      await tap(find.text('قائمتي'));
      await reveal(find.textContaining('رجع: الصورة'));

      // A new item, in a new section, with two sizes.
      await tap(find.text('صنف جديد'));
      await tap(find.textContaining('احفظ وأرسل'));
      expect(find.text('اكتب اسم الصنف'), findsOneWidget);
      await t.enterText(find.byType(TextField).first, 'شاورما');
      await tap(find.text('قسم جديد'));
      await t.enterText(find.byType(TextField).last, 'السندويچ');
      await tap(find.text('ضيف'));
      await tap(find.text('أكثر من حجم'));
      for (final (name, price) in [('صغير', '٣٠٠٠'), ('كبير', '5000')]) {
        final fields = find.descendant(of: find.ancestor(of: find.byWidgetPredicate((w) => w is TextField && w.decoration?.hintText == name), matching: find.byType(Row)).first, matching: find.byType(TextField));
        await tap(fields);
        await t.enterText(fields.first, name);
        await t.enterText(fields.last, price);
      }
      await tap(find.textContaining('احفظ وأرسل'));
      expect(find.text('قائمتي'), findsOneWidget);
      await reveal(find.text('شاورما'));
      expect(find.text('من 3,000 د.ع'), findsOneWidget);

      await tap(find.text('معلومات المحل'));
      await t.enterText(find.byType(TextField).at(1), 'مشويات على الفحم');
      await tap(find.text('احفظ'));
      await tap(find.text('الدوام'));
      await tap(find.byType(Switch));
      expect(find.text('مغلق'), findsOneWidget);
      await tap(find.text('احفظ'));
      await tap(find.text('من ملف Excel'));
      await tap(find.text('اختار الملف'));
      await reveal(find.text('السعر ناقص أو مو رقم.'));
      await tap(find.textContaining('ضيف 4'));
      await tap(find.text('مستحقاتي'));
      expect(find.text('إلك عند الإدارة'), findsOneWidget);
      await tap(find.byTooltip('الشهر السابق'));
      expect(find.text('ماكو حركة بهذا الشهر'), findsOneWidget);
      await tap(find.byType(BackButton).last);

      // With a logo and a place it can open; the management answers a little later.
      await t.runAsync(() => work.seller(90, 'details', {'lat': 35.4, 'lng': 44.4}, (field: 'logo', name: 'l.jpg', bytes: Uint8List(3))));
      await t.runAsync(() => work.seller(90, 'open'));
      clockNow = clockNow.add(const Duration(seconds: 20));
      await tap(find.byType(BackButton).last);
      await t.runAsync(work.refresh);
      await settle(t);
      expect(find.text('يستقبل'), findsOneWidget);
      expect(work.stores.single.pending, 0);
      await tap(find.text('قائمتي'));
      expect(find.text('جهز محلك للافتتاح'), findsNothing);
      await tap(find.byType(Switch));
      expect(find.text('خلص'), findsWidgets);
      await t.pumpWidget(const SizedBox());
      await settle(t, 40);
      work.dispose();
    });
  }

  testWidgets('the opening ends by itself, at once on a tap, and stands still when asked to', (t) async {
    phone(t);
    var done = 0;
    Future<void> open({bool still = false}) => t.pumpWidget(MaterialApp(key: UniqueKey(), theme: appTheme(Brightness.light), home: MediaQuery(data: MediaQueryData(disableAnimations: still), child: Opening(onDone: () => done++))));
    await open();
    for (var i = 0; i < 25; i++) {
      await t.pump(const Duration(milliseconds: 100));
      expect(t.takeException(), isNull);
    }
    expect(done, 0);
    await settle(t, 6);
    expect(done, 1);
    await open();
    await t.pump(const Duration(milliseconds: 300));
    await t.tap(find.byType(Opening));
    expect(done, 2);
    await settle(t, 30);
    expect(done, 2); // once each time
    await open(still: true);
    await t.pump(const Duration(milliseconds: 800));
    expect(done, 3);
  });

  testWidgets('sliding halfway does nothing, all the way does it', (t) async {
    var done = 0;
    await t.pumpWidget(MaterialApp(theme: appTheme(Brightness.light), home: Directionality(textDirection: TextDirection.rtl, child: Center(child: SlideToConfirm('x', onDone: () async => done++)))));
    final knob = find.byIcon(Icons.keyboard_double_arrow_left_rounded);
    await t.drag(knob, const Offset(-300, 0));
    await settle(t);
    expect(done, 0);
    await t.drag(knob, const Offset(-760, 0));
    await settle(t);
    expect(done, 1);
  });
}

class _Through implements Transport {
  _Through(this.act);
  final Future<({int status, Json body})> Function(String method, String path, Json? body, Future<({int status, Json body})> Function(Transport) pass) act;
  @override
  Future<({int status, Json body})> send(String method, String path, {Json? body, String? token, Upload? file}) => act(method, path, body, (t) => t.send(method, path, body: body, token: token));
}
