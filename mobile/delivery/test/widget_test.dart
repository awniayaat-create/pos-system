import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:qalaa/core/api.dart';
import 'package:qalaa/core/bell.dart';
import 'package:qalaa/core/format.dart';
import 'package:qalaa/core/theme.dart';
import 'package:qalaa/core/widgets.dart';
import 'package:qalaa/customer/app.dart';
import 'package:qalaa/customer/auth.dart';
import 'package:qalaa/customer/home.dart';
import 'package:qalaa/customer/state.dart';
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
  Future<({int status, Json body})> send(String method, String path, {Json? body, String? token}) async {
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
    s.setCode('qalaa');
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
      s.setItemQuantity(store, menu.first.items.first, 2);
      await settle(t);
      await t.tap(find.text('شوف السلة'));
      await settle(t, 16);
      expect(find.text('المجموع'), findsOneWidget);
      expect(find.text('كمل الطلب'), findsOneWidget);
      expect(t.takeException(), isNull);
      await t.pumpWidget(const SizedBox());
      await settle(t, 40);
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

  testWidgets('sliding halfway does nothing, all the way does it', (t) async {
    var done = 0;
    await t.pumpWidget(MaterialApp(theme: qalaaTheme(Brightness.light), home: Directionality(textDirection: TextDirection.rtl, child: Center(child: SlideToConfirm('x', onDone: () async => done++)))));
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
  Future<({int status, Json body})> send(String method, String path, {Json? body, String? token}) => act(method, path, body, (t) => t.send(method, path, body: body, token: token));
}
