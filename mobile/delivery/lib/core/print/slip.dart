import 'dart:ui' as ui;

import 'package:flutter/painting.dart';

/// What comes out of a printer, as steps down the page. Printers cannot join Arabic letters, so the app draws the
/// slip and sends a picture: the same drawing for a till roll and for A4.
sealed class Op {
  const Op();
}

class Words extends Op {
  const Words(this.text, {this.size = 1, this.bold = false, this.center = false, this.indent = 0});
  final String text;
  final double size, indent;
  final bool bold, center;
}

/// Something at the start of the line, and its number at the end.
class Pair extends Op {
  const Pair(this.start, this.end, {this.size = 1, this.bold = false});
  final String start, end;
  final double size;
  final bool bold;
}

/// A line of a table: each cell takes its share of the width.
class Cells extends Op {
  const Cells(this.cells, this.shares, {this.bold = false});
  final List<String> cells;
  final List<int> shares;
  final bool bold;
}

class Rule extends Op {
  const Rule();
}

class Gap extends Op {
  const Gap([this.size = .6]);
  final double size;
}

/// Paper and the dots across it. A roll is as long as the slip; a sheet is cut into pages.
enum Paper {
  roll80(576, 24, 8, 80, 'رول 80 ملم'),
  roll58(384, 24, 4, 58, 'رول 58 ملم'),
  a4(1654, 36, 118, 210, 'ورق A4');

  const Paper(this.dots, this.base, this.margin, this.mm, this.label);
  final int dots;
  final double base, margin;
  final int mm;
  final String label;
  bool get roll => this != a4;

  /// The longest picture made at once; a longer slip goes on in the next.
  double get longest => roll ? 3600 : 2339;
}

class Slip {
  const Slip(this.name, this.ops);
  final String name;
  final List<Op> ops;

  /// The drawn pages, black on white. [scale] draws finer than the paper's dots, for a PDF.
  Future<List<ui.Image>> draw(Paper paper, {double scale = 1}) async {
    final room = paper.dots - paper.margin * 2, top = paper.roll ? 8.0 : paper.margin, most = paper.longest - top * 2;
    final pages = <List<(double, _Set)>>[[]];
    var y = 0.0;
    for (final op in ops) {
      final set = _Set(op, paper, room);
      if (y + set.height > most && pages.last.isNotEmpty) {
        pages.add([]);
        y = 0;
      }
      pages.last.add((y, set));
      y += set.height;
    }
    final out = <ui.Image>[];
    for (final page in pages) {
      final end = page.isEmpty ? 0.0 : page.last.$1 + page.last.$2.height;
      final height = paper.roll ? end + top * 2 : paper.longest;
      final recorder = ui.PictureRecorder();
      final canvas = Canvas(recorder)
        ..scale(scale)
        ..drawRect(Rect.fromLTWH(0, 0, paper.dots.toDouble(), height), Paint()..color = const Color(0xFFFFFFFF))
        ..translate(paper.margin, top);
      for (final (at, set) in page) {
        set.paint(canvas, at);
      }
      final picture = recorder.endRecording();
      out.add(await picture.toImage((paper.dots * scale).round(), (height * scale).ceil()));
      picture.dispose();
    }
    return out;
  }
}

/// One step, measured.
class _Set {
  _Set(Op op, Paper paper, this.room) {
    final base = paper.base;
    TextPainter words(String text, double size, bool bold, double width, {TextAlign align = TextAlign.start}) => TextPainter(
          text: TextSpan(text: text, style: TextStyle(fontFamily: 'Plex', fontSize: base * size, height: 1.4, fontWeight: bold ? FontWeight.w700 : FontWeight.w500, color: const Color(0xFF000000))),
          textDirection: TextDirection.rtl,
          textAlign: align,
        )..layout(minWidth: align == TextAlign.center ? width : 0, maxWidth: width);
    switch (op) {
      case Words():
        final indent = op.indent * base;
        final t = words(op.text, op.size, op.bold, room - indent, align: op.center ? TextAlign.center : TextAlign.start);
        parts.add((op.center ? 0 : room - indent - t.width, t));
        height = t.height;
      case Pair():
        final end = words(op.end, op.size, op.bold, room * .6);
        final start = words(op.start, op.size, op.bold, room - end.width - base * .6);
        parts
          ..add((room - start.width, start))
          ..add((0, end));
        height = start.height > end.height ? start.height : end.height;
      case Cells():
        final sum = op.shares.fold(0, (a, b) => a + b);
        var x = room;
        height = 0;
        for (final (i, cell) in op.cells.indexed) {
          final width = room * op.shares[i] / sum;
          final t = words(cell, 1, op.bold, width - base * .4);
          parts.add((x - t.width, t));
          x -= width;
          if (t.height > height) height = t.height;
        }
        height += base * .25;
      case Rule():
        rule = true;
        height = base * .8;
      case Gap():
        height = base * op.size;
    }
  }

  final double room;
  final parts = <(double, TextPainter)>[];
  bool rule = false;
  late double height;

  void paint(Canvas canvas, double y) {
    if (rule) canvas.drawRect(Rect.fromLTWH(0, y + height / 2 - 1, room, 2), Paint()..color = const Color(0xFF000000));
    for (final (x, t) in parts) {
      t.paint(canvas, Offset(x, y));
      t.dispose();
    }
  }
}
