import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:nuqta_waiter/api.dart';
import 'package:nuqta_waiter/screens/floor.dart';
import 'package:nuqta_waiter/session.dart';
import 'package:nuqta_waiter/sound.dart';
import 'package:nuqta_waiter/strings.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  testWidgets('the floor opens in 3D with a tour, rings when food becomes ready, and switches to tiles', (tester) async {
    tester.view.physicalSize = const Size(800, 1300);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    SharedPreferences.setMockInitialValues({});
    final session = await Session.load();
    sounds.output = null;
    sounds.played.clear();
    appLanguage.value = 'en';
    var ready = false;
    session.api = Api('pos.example.com', token: 't', client: MockClient((req) async {
      if (req.url.path == '/api/v1/pos/restaurant/waiter') {
        return http.Response(
            jsonEncode({
              'registers': [{'id': 1, 'name': 'Hall'}],
              'configId': 1,
              'catalog': {'products': [], 'categories': []},
              'floors': [
                {'id': 1, 'name': 'Main', 'markers': [{'type': 'kitchen', 'label': null, 'x': 20, 'y': 1, 'w': 3, 'h': 3}], 'tables': [
                  {'id': 3, 'floor_id': 1, 'name': 'T1', 'seats': 4, 'shape': 'square', 'x': 2, 'y': 2, 'w': 3, 'h': 3},
                ]},
              ],
              'options': {'groups': [], 'products': {}},
              'waiter': {'id': 1, 'name': 'Ali'},
              'currency': 'IQD',
              'decimals': 0,
              'sound': {'enabled': true, 'volume': 70, 'theme': 'soft', 'keys': false},
            }),
            200);
      }
      return http.Response(jsonEncode({'tickets': [{'uuid': 'b1', 'table_id': 3, 'name': 'T1', 'total': 9000, 'guests': 2, 'ready': ready}]}), 200);
    }));

    await tester.pumpWidget(MaterialApp(home: FloorScreen(session: session, onSignedOut: () {})));
    await tester.pumpAndSettle(const Duration(milliseconds: 100));
    expect(sounds.prefs.value.theme, 'soft');
    expect(find.text('The hall in 3D'), findsOneWidget);
    await tester.tap(find.text('Skip'));
    await tester.pumpAndSettle(const Duration(milliseconds: 100));
    expect(session.tourSeen('floor3d'), isTrue);
    expect(find.text('Kitchen'), findsOneWidget);
    expect(find.text('9,000 د.ع'), findsOneWidget);
    expect(sounds.played, isEmpty);

    ready = true;
    await tester.pump(const Duration(seconds: 15));
    await tester.pump(const Duration(milliseconds: 100));
    expect(sounds.played, ['notify']);
    expect(find.text('Ready: T1'), findsOneWidget);

    await tester.tap(find.byTooltip('Tiles view'));
    await tester.pump(const Duration(milliseconds: 100));
    expect(session.floorView, '2d');
    expect(find.text('Main'), findsOneWidget);

    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(seconds: 5));
  });
}
