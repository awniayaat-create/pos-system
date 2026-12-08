import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:nuqta_waiter/api.dart';
import 'package:nuqta_waiter/screens/floor.dart';
import 'package:nuqta_waiter/screens/home.dart';
import 'package:nuqta_waiter/session.dart';
import 'package:nuqta_waiter/sound.dart';
import 'package:nuqta_waiter/strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

Future<Session> signedIn(List<Map<String, dynamic>>? screens, {Map<String, Object> prefs = const {}}) async {
  SharedPreferences.setMockInitialValues({'tour.floor3d': true, ...prefs});
  final session = await Session.load();
  sounds.output = null;
  appLanguage.value = 'en';
  session.api = Api('pos.example.com', token: 't', client: MockClient((req) async {
    if (req.url.path == '/api/v1/app/screens') {
      return screens == null ? http.Response('{"message":"Not Found"}', 404) : http.Response(jsonEncode({'screens': screens}), 200);
    }
    if (req.url.path == '/api/v1/pos/restaurant/waiter') {
      return http.Response(jsonEncode({'registers': [], 'configId': 0, 'floors': []}), 200);
    }
    return http.Response(jsonEncode({'tickets': []}), 200);
  }));
  return session;
}

void main() {
  testWidgets('the home shows the screens the user may open and pins one to open at start', (tester) async {
    final session = await signedIn([
      {'key': 'waiter', 'native': true},
      {'key': 'cashier', 'native': false},
      {'key': 'kitchen', 'native': false},
      {'key': 'dashboard', 'native': false},
    ]);
    await tester.pumpWidget(MaterialApp(home: HomeScreen(session: session, onSignedOut: () {})));
    await tester.pumpAndSettle();
    expect(find.text('Tables'), findsOneWidget);
    expect(find.text('Cashier'), findsOneWidget);
    expect(find.text('Kitchen screen'), findsOneWidget);
    expect(find.text('Manager app'), findsNothing);
    expect(find.byType(FloorScreen), findsNothing);

    await tester.tap(find.byTooltip('Open when the app starts').at(1));
    await tester.pump();
    expect(session.startScreen, 'cashier');
    await tester.tap(find.byTooltip('Open when the app starts').at(1));
    await tester.pump();
    expect(session.startScreen, isNull);

    await tester.tap(find.text('Tables'));
    await tester.pumpAndSettle();
    expect(find.byType(FloorScreen), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 20));
  });

  testWidgets('a waiter goes straight to the tables, also on an older server', (tester) async {
    final session = await signedIn(null);
    await tester.pumpWidget(MaterialApp(home: HomeScreen(session: session, onSignedOut: () {})));
    await tester.pumpAndSettle();
    expect(find.byType(FloorScreen), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 20));
  });

  test('every language has every text', () {
    expect(missingKeys('ar'), isEmpty);
    expect(missingKeys('ckb'), isEmpty);
  });
}
