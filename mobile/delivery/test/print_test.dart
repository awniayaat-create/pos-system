import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:qalaa/core/models.dart';
import 'package:qalaa/core/print/printer.dart';
import 'package:qalaa/core/print/printer_page.dart';
import 'package:qalaa/core/print/slip.dart';
import 'package:qalaa/core/print/slips.dart';
import 'package:qalaa/core/theme.dart';
import 'package:qalaa/core/wide.dart';
import 'package:shared_preferences/shared_preferences.dart';

Order order({int lines = 2}) => Order({
      'uuid': 'u', 'number': 'WM-1', 'state': 'new', 'pickup': false, 'store': {'id': 1, 'name': 'برغر القلعة'}, 'subtotal': 17000, 'delivery_fee': 1500, 'discount': 1000, 'total': 17500,
      'address': 'شارع بغداد، قرب الجامع', 'note': 'دك الجرس', 'placed_at': '2026-05-01T12:00:00Z', 'customer': {'name': 'زينب', 'phone': '07701234567'},
      'lines': [for (var i = 0; i < lines; i++) {'product_id': i, 'name': 'برغر دبل', 'quantity': 2, 'unit_price': 8500, 'note': 'بدون بصل', 'options': []}],
    });

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  setUpAll(() async {
    final plex = FontLoader('Plex');
    for (final w in const ['Regular', 'Medium', 'SemiBold', 'Bold']) {
      plex.addFont(rootBundle.load('assets/fonts/IBMPlexSansArabic-$w.ttf'));
    }
    await plex.load();
  });
  tearDown(() => Printer.instead = null);

  test('a picture becomes bands of dots a thermal printer reads', () {
    // 9 dots wide, 3 rows: black at the first dot of every row, and at the last of the second.
    final rgba = ByteData(9 * 3 * 4);
    for (var i = 0; i < 27; i++) {
      final black = i % 9 == 0 || i == 17;
      rgba.setUint32(i * 4, black ? 0x000000FF : 0xFFFFFFFF);
    }
    final parts = Printer.raster(rgba, 9, 3, band: 2);
    expect(parts, [
      [0x1D, 0x76, 0x30, 0, 2, 0, 2, 0, 0x80, 0, 0x80, 0x80],
      [0x1D, 0x76, 0x30, 0, 2, 0, 1, 0, 0x80, 0],
    ]);
  });

  test('slips are as wide as the paper, a sheet is cut into pages, and Arabic leaves ink', () async {
    for (final paper in Paper.values) {
      final pages = await orderSlip(order()).draw(paper);
      expect(pages.single.width, paper.dots);
      final data = (await pages.single.toByteData())!;
      var ink = 0;
      for (var i = 0; i < data.lengthInBytes; i += 4) {
        if (data.getUint8(i) < 100) ink++;
      }
      expect(ink, greaterThan(3000));
    }
    final long = await orderSlip(order(lines: 60)).draw(Paper.a4);
    expect(long.length, greaterThan(1));
    expect(long.every((p) => p.height == 2339), isTrue);
  });

  test('each way of printing gets what it understands, one job after the other', () async {
    SharedPreferences.setMockInitialValues({});
    final prefs = await SharedPreferences.getInstance();
    final got = <(Via, List<Uint8List>)>[];
    Printer.instead = (via, parts) async => got.add((via, parts));
    final p = Printer(prefs);
    expect(p.known, isFalse);
    await p.print([orderSlip(order())]);
    expect(String.fromCharCodes(got.single.$2.single.take(5)), '%PDF-');
    p
      ..via = Via.network
      ..paper = Paper.roll58;
    await expectLater(p.print([orderSlip(order())]), throwsA(isA<PrintProblem>())); // no address yet
    p.address = '192.168.1.50';
    await p.save();
    got.clear();
    await Future.wait([Printer(prefs).print([orderSlip(order(), kitchen: true), orderSlip(order())]), Printer(prefs).print([testSlip('x')])]);
    expect(got.length, 3);
    for (final (via, parts) in got) {
      expect(via, Via.network);
      expect(parts.first.take(2), [0x1B, 0x40]);
      expect(parts[1].take(6), [0x1D, 0x76, 0x30, 0, 48, 0]);
      expect(parts.last, containsAllInOrder([0x1D, 0x56]));
    }
    final bridge = Printer(prefs)..via = Via.bridge;
    got.clear();
    await bridge.print([testSlip('x')]);
    expect(got.single.$2.single.sublist(1, 4), 'PNG'.codeUnits);
  });

  testWidgets('the printer page keeps what was chosen, and refuses half an address', (t) async {
    t.view
      ..physicalSize = const Size(390 * 3, 844 * 3)
      ..devicePixelRatio = 3;
    addTearDown(t.view.reset);
    SharedPreferences.setMockInitialValues({});
    final prefs = (await t.runAsync(SharedPreferences.getInstance))!;
    await t.pumpWidget(MaterialApp(theme: appTheme(Brightness.light), home: Directionality(textDirection: TextDirection.rtl, child: PrinterPage(prefs))));
    await t.tap(find.text('حرارية واي فاي'));
    await t.pumpAndSettle();
    expect(find.text('ورق A4'), findsNothing);
    await t.enterText(find.byType(TextField), 'my printer');
    await t.tap(find.text('احفظ'));
    await t.pumpAndSettle();
    expect(Printer(prefs).known, isFalse);
    await t.enterText(find.byType(TextField), '192.168.1.50:9100');
    await t.tap(find.text('رول 58 ملم'));
    await t.pump();
    await t.tap(find.text('احفظ'));
    await t.pumpAndSettle();
    final p = Printer(prefs);
    expect((p.via, p.address, p.paper), (Via.network, '192.168.1.50:9100', Paper.roll58));
  });

  testWidgets('on a computer the app keeps a phone width, on a phone it fills the screen', (t) async {
    addTearDown(t.view.reset);
    t.view.devicePixelRatio = 1;
    Size? seen;
    Future<void> at(Size size) async {
      t.view.physicalSize = size;
      await t.pumpWidget(MaterialApp(theme: appTheme(Brightness.light), builder: (_, child) => Wide(on: true, name: 'x', line: 'y', child: child!), home: Builder(builder: (context) {
        seen = MediaQuery.sizeOf(context);
        return const SizedBox.expand();
      })));
      await t.pump();
      expect(t.takeException(), isNull);
    }

    await at(const Size(1440, 900));
    expect(seen, const Size(480, 852));
    await at(const Size(390, 844));
    expect(seen, const Size(390, 844));
  });
}
