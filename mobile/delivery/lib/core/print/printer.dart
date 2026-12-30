import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:print_bluetooth_thermal/print_bluetooth_thermal.dart';
import 'package:printing/printing.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'slip.dart';

/// How a slip reaches paper.
enum Via {
  /// The phone's or the browser's own print window: any printer it knows, or a PDF.
  system,

  /// A thermal printer with an address on the shop's network (port 9100).
  network,

  /// A small thermal printer over Bluetooth.
  bluetooth,

  /// The hardware bridge on the cashier's computer (hardware-bridge/): the printer the shop has already, without a window.
  bridge;

  /// Prints by itself, so it can follow an accepted order.
  bool get silent => this != system;

  /// A browser may not open a printer's port or its Bluetooth by itself; it may call the bridge on its own computer.
  static List<Via> get offered => kIsWeb ? const [system, bridge] : const [system, network, bluetooth];
}

class PrintProblem implements Exception {
  const PrintProblem(this.message);
  final String message;
}

/// The printer of this device, and everything that has to do with it.
class Printer {
  Printer(this.prefs)
      : via = Via.values.asNameMap()[prefs.getString('printer_via')] ?? Via.system,
        paper = Paper.values.asNameMap()[prefs.getString('printer_paper')] ?? Paper.roll80,
        address = prefs.getString('printer_address') ?? '',
        name = prefs.getString('printer_name') ?? '',
        token = prefs.getString('printer_token') ?? '',
        auto = prefs.getBool('printer_auto') ?? false,
        kitchen = prefs.getBool('printer_kitchen') ?? true,
        bill = prefs.getBool('printer_bill') ?? true;

  final SharedPreferences prefs;
  Via via;
  Paper paper;

  /// host[:port], a Bluetooth address, or the bridge's web address.
  String address;
  String name, token;

  /// Print when an order is accepted; which copies.
  bool auto, kitchen, bill;

  bool get known => prefs.containsKey('printer_via');
  bool get ready => via == Via.system || address.isNotEmpty;

  Future<void> save() async {
    await prefs.setString('printer_via', via.name);
    await prefs.setString('printer_paper', paper.name);
    await prefs.setString('printer_address', address);
    await prefs.setString('printer_name', name);
    await prefs.setString('printer_token', token);
    await prefs.setBool('printer_auto', auto);
    await prefs.setBool('printer_kitchen', kitchen);
    await prefs.setBool('printer_bill', bill);
  }

  /// Takes the bytes instead of a printer, in tests.
  @visibleForTesting
  static Future<void> Function(Via via, List<Uint8List> parts)? instead;

  static Future<void> _line = Future.value();

  /// One at a time: two orders accepted together come out one after the other.
  Future<void> print(List<Slip> slips) {
    final job = _line.then((_) => _print(slips));
    _line = job.catchError((_) {});
    return job;
  }

  Future<void> _print(List<Slip> slips) async {
    if (slips.isEmpty) return;
    if (!ready) throw const PrintProblem('حدد الطابعة أول من إعدادات الطابعة.');
    if (via == Via.system) {
      final format = pageOf(paper);
      final bytes = await pdfOf(slips, paper);
      if (instead != null) return instead!(via, [bytes]);
      await Printing.layoutPdf(onLayout: (_) => bytes, name: slips.first.name, format: format, dynamicLayout: false);
      return;
    }
    for (final slip in slips) {
      final pages = await slip.draw(paper);
      if (via == Via.bridge) {
        for (final page in pages) {
          final png = (await page.toByteData(format: ui.ImageByteFormat.png))!.buffer.asUint8List();
          page.dispose();
          await (instead != null ? instead!(via, [png]) : _bridge(png, page == pages.last));
        }
        continue;
      }
      final parts = <Uint8List>[Uint8List.fromList(const [0x1B, 0x40, 0x1B, 0x33, 0])]; // start, no space between lines
      for (final page in pages) {
        parts.addAll(raster((await page.toByteData())!, page.width, page.height));
        page.dispose();
      }
      parts.add(Uint8List.fromList(const [0x1B, 0x4A, 120, 0x1D, 0x56, 66, 0, 0x1B, 0x32])); // out, cut, back to normal
      await (instead != null ? instead!(via, parts) : via == Via.network ? _network(parts) : _bluetooth(parts));
    }
  }

  /// ESC/POS pictures (GS v 0), in bands a small printer's memory can hold.
  static List<Uint8List> raster(ByteData rgba, int width, int height, {int band = 96}) {
    final across = (width + 7) >> 3;
    final out = <Uint8List>[];
    for (var top = 0; top < height; top += band) {
      final rows = height - top < band ? height - top : band;
      final part = Uint8List(8 + across * rows)..setAll(0, [0x1D, 0x76, 0x30, 0, across & 255, across >> 8, rows & 255, rows >> 8]);
      for (var y = 0; y < rows; y++) {
        for (var x = 0; x < width; x++) {
          final at = ((top + y) * width + x) * 4;
          final light = (rgba.getUint8(at) * 299 + rgba.getUint8(at + 1) * 587 + rgba.getUint8(at + 2) * 114) ~/ 1000;
          if (light < 150) part[8 + y * across + (x >> 3)] |= 0x80 >> (x & 7);
        }
      }
      out.add(part);
    }
    return out;
  }

  static PdfPageFormat pageOf(Paper paper) => paper.roll ? PdfPageFormat(paper.mm * PdfPageFormat.mm, double.infinity) : PdfPageFormat.a4;

  static Future<Uint8List> pdfOf(List<Slip> slips, Paper paper) async {
    final doc = pw.Document();
    final width = paper.mm * PdfPageFormat.mm;
    // The dots of a roll printer cover less than its paper: 72 of 80 mm, 48 of 58.
    final printed = paper.roll ? paper.dots / 8 * PdfPageFormat.mm : width;
    for (final slip in slips) {
      for (final page in await slip.draw(paper, scale: paper.roll ? 2 : 1)) {
        final png = pw.MemoryImage((await page.toByteData(format: ui.ImageByteFormat.png))!.buffer.asUint8List());
        final height = paper.roll ? printed * page.height / page.width : PdfPageFormat.a4.height;
        page.dispose();
        doc.addPage(pw.Page(pageFormat: PdfPageFormat(width, height), margin: pw.EdgeInsets.zero, build: (_) => pw.Center(child: pw.Image(png, width: printed, height: height, fit: pw.BoxFit.fill))));
      }
    }
    return doc.save();
  }

  Future<void> _network(List<Uint8List> parts) async {
    final at = address.split(':');
    Socket? socket;
    try {
      socket = await Socket.connect(at.first, at.length > 1 ? int.parse(at[1]) : 9100, timeout: const Duration(seconds: 6));
      parts.forEach(socket.add);
      await socket.flush().timeout(const Duration(seconds: 20));
      await socket.close().timeout(const Duration(seconds: 5), onTimeout: () => null);
    } on Exception {
      throw const PrintProblem('ما وصلنا للطابعة. تأكد إنها شغالة وعلى نفس الواي فاي، وإن العنوان صحيح.');
    } finally {
      socket?.destroy();
    }
  }

  Future<void> _bluetooth(List<Uint8List> parts) async {
    const failed = PrintProblem('ما اتصلنا بالطابعة. تأكد إنها شغالة وقريبة ومو مربوطة بجهاز ثاني.');
    await _allowed();
    if (!await PrintBluetoothThermal.connect(macPrinterAddress: address)) throw failed;
    try {
      if (defaultTargetPlatform == TargetPlatform.iOS) await Future<void>.delayed(const Duration(milliseconds: 1500)); // it still looks for where to write
      for (final p in parts) {
        // A plain list: the plugin does not take typed ones on Android.
        if (!await PrintBluetoothThermal.writeBytes(p.toList())) throw failed;
      }
      await Future<void>.delayed(const Duration(milliseconds: 1500)); // closing at once would cut off the end
    } finally {
      await PrintBluetoothThermal.disconnect;
    }
  }

  static Future<void> _allowed() async {
    final ok = await PrintBluetoothThermal.isPermissionBluetoothGranted;
    if (!ok && defaultTargetPlatform != TargetPlatform.iOS) throw const PrintProblem('اسمح للتطبيق بالبلوتوث من إعدادات الموبايل.');
    var on = await PrintBluetoothThermal.bluetoothEnabled;
    for (var i = 0; !on && i < 4 && defaultTargetPlatform == TargetPlatform.iOS; i++) {
      await Future<void>.delayed(const Duration(milliseconds: 600)); // iPhone says so a moment after it is asked
      on = await PrintBluetoothThermal.bluetoothEnabled;
    }
    if (!on) throw const PrintProblem('شغل البلوتوث، واسمح للتطبيق باستخدامه.');
  }

  /// Android: the printers paired in its settings. iPhone: what is near.
  static Future<List<({String name, String address})>> nearby() async {
    await _allowed();
    return [for (final b in await PrintBluetoothThermal.pairedBluetooths) (name: b.name, address: b.macAdress)];
  }

  Future<void> _bridge(Uint8List png, bool last) async {
    try {
      final answer = await http.post(Uri.parse('${address.replaceFirst(RegExp(r'/+$'), '')}/print'), headers: {'Content-Type': 'application/json', if (token.isNotEmpty) 'X-Bridge-Token': token}, body: jsonEncode({'image': base64Encode(png), 'cut': last})).timeout(const Duration(seconds: 10));
      if (answer.statusCode != 200) throw PrintProblem('جسر الأجهزة ما قبل الطباعة: ${answer.statusCode}');
    } on PrintProblem {
      rethrow;
    } catch (_) {
      throw const PrintProblem('ما رد جسر الأجهزة. شغله على نفس الحاسبة وحاول مرة ثانية.');
    }
  }
}
