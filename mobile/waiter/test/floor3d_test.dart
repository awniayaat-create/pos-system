import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:nuqta_waiter/floor3d/floor3d_view.dart';
import 'package:nuqta_waiter/floor3d/geometry.dart';
import 'package:nuqta_waiter/floor3d/scene.dart';
import 'package:nuqta_waiter/models.dart';
import 'package:nuqta_waiter/strings.dart';
import 'package:nuqta_waiter/tour.dart';

Floor hall() => Floor.fromJson({
      'id': 1,
      'name': 'Hall',
      'markers': [
        {'type': 'kitchen', 'label': 'Grill', 'x': 21, 'y': 1, 'w': 3, 'h': 3},
        {'type': 'entrance', 'label': null, 'x': 10, 'y': 15, 'w': 3, 'h': 1},
      ],
      'tables': [
        {'id': 1, 'floor_id': 1, 'name': '1', 'seats': 4, 'shape': 'square', 'x': 1, 'y': 1, 'w': 3, 'h': 3},
        {'id': 2, 'floor_id': 1, 'name': 'T2', 'seats': 2, 'shape': 'round', 'x': 8, 'y': 6, 'w': 3, 'h': 3},
      ],
    });

OpenBill bill(int table, {bool ready = false, bool unsent = false}) =>
    OpenBill.fromJson({'uuid': 'b$table', 'table_id': table, 'name': 'T$table', 'total': 12000, 'guests': 2, 'ready': ready, 'unsent': unsent});

void main() {
  test('grid boxes are centred on the origin and mirrored in Arabic', () {
    final ltr = cellCenter(0, 0, 2, 2, cols: 24, rows: 16);
    expect(ltr.x, -11);
    expect(ltr.z, -7);
    expect(cellCenter(0, 0, 2, 2, cols: 24, rows: 16, rtl: true).x, 11);
  });

  test('chairs go round a round table and along the long sides of a long one', () {
    expect(chairSpots('round', 6, 3, 3).length, 6);
    final long = chairSpots('square', 6, 6, 2);
    expect(long.where((s) => s.z.abs() > 0.8).length, 6);
    expect(chairSpots('square', 0, 2, 2), isEmpty);
  });

  test('the camera puts its target in the middle of the screen and hides points behind it', () {
    const cam = OrbitCamera(yaw: 0.4, pitch: 0.8, distance: 20);
    final c = cam.project(const Vec3(0, 0, 0), 400, 300)!;
    expect(c.x, closeTo(200, 0.001));
    expect(c.y, closeTo(150, 0.001));
    expect(cam.project(cam.eye + (cam.eye - cam.target), 400, 300), isNull);
    // Nearer points look bigger.
    expect(cam.project(cam.eye * 0.5, 400, 300)!.scale, greaterThan(c.scale));
    expect(cam.copyWith(pitch: 5).pitch, OrbitCamera.maxPitch);
    expect(fitDistance(24, 16, aspect: 0.5), greaterThan(fitDistance(24, 16, aspect: 2)));
  });

  test('a point is found inside a polygon', () {
    final square = [(x: 0.0, y: 0.0), (x: 10.0, y: 0.0), (x: 10.0, y: 10.0), (x: 0.0, y: 10.0)];
    expect(insidePolygon(square, 5, 5), isTrue);
    expect(insidePolygon(square, 15, 5), isFalse);
  });

  test('tables take their state from their bills', () {
    expect(tableState(1, []), TableState.free);
    expect(tableState(1, [bill(1)]), TableState.busy);
    expect(tableState(1, [bill(1, unsent: true)]), TableState.unsent);
    expect(tableState(1, [bill(1, unsent: true), bill(1, ready: true)]), TableState.ready);
  });

  test('the scene has a top per table, chairs, markers and pins', () {
    final scene = buildFloor(hall(), [bill(2, ready: true)]);
    expect(scene.cols, 24);
    expect(scene.solids.where((s) => s.tableId != null).length, 2);
    expect(scene.pins.where((p) => p.table != null).length, 2);
    expect(scene.pins.where((p) => p.marker != null).length, 2);
    final ring = scene.decals.firstWhere((d) => d.tableId == 2);
    expect(ring.color, stateColors[TableState.ready]);
    // 4 + 2 chairs, three solids each.
    expect(scene.solids.length, 2 * 2 + 6 * 3 + 2);
    expect(gridSize(Floor.fromJson({'id': 2, 'name': 'Big', 'tables': [{'id': 9, 'x': 30, 'y': 2, 'w': 2, 'h': 2}]})).cols, 32);
  });

  testWidgets('the 3D floor shows a pin per table and opens a table from its pin', (tester) async {
    appLanguage.value = 'en';
    tester.view.physicalSize = const Size(800, 1200);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    DiningTable? opened;
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(body: Floor3DView(floor: hall(), bills: [bill(1), bill(2, ready: true)], onOpen: (t) => opened = t)),
    ));
    await tester.pump();
    expect(find.text('T2'), findsOneWidget);
    expect(find.text('Grill'), findsOneWidget);
    expect(find.text('Entrance'), findsOneWidget);
    expect(find.text('12,000 د.ع'), findsOneWidget);
    expect(find.text('Ready'), findsWidgets);
    await tester.tap(find.text('T2'));
    await tester.pump(const Duration(milliseconds: 400));
    expect(opened?.name, 'T2');

    // Turning and zooming keep everything drawn.
    await tester.tap(find.byTooltip('Turn'));
    await tester.pump(const Duration(milliseconds: 700));
    await tester.drag(find.byType(CustomPaint).first, const Offset(-120, 40));
    await tester.pump(const Duration(milliseconds: 500));
    expect(find.text('T2'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('the guided tour walks through its steps', (tester) async {
    appLanguage.value = 'en';
    final key = GlobalKey();
    late BuildContext ctx;
    await tester.pumpWidget(MaterialApp(home: Scaffold(body: Builder(builder: (c) {
      ctx = c;
      return Center(child: SizedBox(key: key, width: 100, height: 40));
    }))));
    var closed = false;
    showTour(ctx, [TourStep('tour_stage_title', 'tour_stage_body', target: key), const TourStep('tour_pins_title', 'tour_pins_body')]).then((_) => closed = true);
    await tester.pumpAndSettle();
    expect(find.text('The hall in 3D'), findsOneWidget);
    expect(find.text('1 / 2'), findsOneWidget);
    await tester.tap(find.text('Next'));
    await tester.pumpAndSettle();
    expect(find.text('Table pins'), findsOneWidget);
    await tester.tap(find.text('Got it'));
    await tester.pumpAndSettle();
    expect(find.text('Table pins'), findsNothing);
    expect(closed, isTrue);
  });
}
