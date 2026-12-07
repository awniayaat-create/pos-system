import 'dart:math';

import '../models.dart';
import 'geometry.dart';

/// A table's state on the floor, from its open bills.
enum TableState { free, busy, unsent, ready }

TableState tableState(int tableId, List<OpenBill> bills) {
  final mine = bills.where((b) => b.tableId == tableId);
  if (mine.isEmpty) return TableState.free;
  if (mine.any((b) => b.ready)) return TableState.ready;
  if (mine.any((b) => b.unsent)) return TableState.unsent;
  return TableState.busy;
}

const stateColors = {
  TableState.free: 0xFF94A3B8,
  TableState.busy: 0xFF4F46E5,
  TableState.unsent: 0xFFB45309,
  TableState.ready: 0xFF15803D,
};

/// An upright prism: a convex outline on the floor (x, z) raised from y0 to y1.
class Solid {
  Solid(this.outline, this.y0, this.y1, this.color, {this.tableId});
  final List<({double x, double z})> outline;
  final double y0, y1;
  final int color;

  /// Set on table tops, to open a table by tapping it.
  final int? tableId;

  Vec3 get center {
    final x = outline.fold(0.0, (s, p) => s + p.x) / outline.length;
    final z = outline.fold(0.0, (s, p) => s + p.z) / outline.length;
    return Vec3(x, (y0 + y1) / 2, z);
  }
}

/// A flat shape lying on the floor (rings under tables, entrance mats).
class Decal {
  Decal(this.outline, this.color, {this.tableId});
  final List<({double x, double z})> outline;
  final int color;
  final int? tableId;
}

/// Where a label is pinned above the floor.
class Pin {
  Pin(this.at, {this.table, this.marker});
  final Vec3 at;
  final DiningTable? table;
  final FloorMarker? marker;
}

class FloorScene {
  FloorScene(this.cols, this.rows, this.solids, this.decals, this.pins);
  final int cols, rows;
  final List<Solid> solids;
  final List<Decal> decals;
  final List<Pin> pins;
}

List<({double x, double z})> rect(double cx, double cz, double w, double d, [double angle = 0]) {
  final c = cos(angle), s = sin(angle);
  return [
    for (final p in [(-w / 2, -d / 2), (w / 2, -d / 2), (w / 2, d / 2), (-w / 2, d / 2)])
      (x: cx + p.$1 * c + p.$2 * s, z: cz - p.$1 * s + p.$2 * c),
  ];
}

List<({double x, double z})> circle(double cx, double cz, double r, [int sides = 20]) => [
      for (var i = 0; i < sides; i++) (x: cx + cos(i / sides * 2 * pi) * r, z: cz + sin(i / sides * 2 * pi) * r),
    ];

const wood = 0xFFC19468, metal = 0xFF2B2F36, steel = 0xFFC9CDD3, wall = 0xFFF1EEE9, leaf = 0xFF3F8F5A, pot = 0xFFB45F3C;

/// The floor's grid: at least 24 × 16 cells (the dashboard's plan), larger when something is placed further.
({int cols, int rows}) gridSize(Floor floor) {
  var cols = 24, rows = 16;
  for (final t in floor.tables) {
    cols = max(cols, t.x + t.w);
    rows = max(rows, t.y + t.h);
  }
  for (final m in floor.markers) {
    cols = max(cols, m.x + m.w);
    rows = max(rows, m.y + m.h);
  }
  return (cols: cols, rows: rows);
}

/// Builds the solids, floor decals and pins of a floor. [primary] colours counters and mats.
FloorScene buildFloor(Floor floor, List<OpenBill> bills, {bool rtl = true, int primary = 0xFF4F46E5}) {
  final size = gridSize(floor);
  final solids = <Solid>[], decals = <Decal>[], pins = <Pin>[];
  for (final t in floor.tables) {
    final c = cellCenter(t.x, t.y, t.w, t.h, cols: size.cols, rows: size.rows, rtl: rtl);
    final state = tableState(t.id, bills);
    final color = stateColors[state]!;
    final round = t.shape == 'round';
    final r = min(t.w, t.h) * 0.4;
    // A ring on the floor in the table's state colour.
    decals.add(Decal(round ? circle(c.x, c.z, r + 0.95, 28) : rect(c.x, c.z, t.w * 0.8 + 1.7, t.h * 0.8 + 1.7), color, tableId: t.id));
    // Pedestal and top.
    solids.add(Solid(rect(c.x, c.z, 0.16, 0.16), 0, 0.72, metal));
    solids.add(Solid(round ? circle(c.x, c.z, r) : rect(c.x, c.z, t.w * 0.8, t.h * 0.8), 0.72, 0.8, wood, tableId: t.id));
    for (final s in chairSpots(t.shape, t.seats, t.w.toDouble(), t.h.toDouble())) {
      final sx = rtl ? -s.x : s.x;
      final x = c.x + sx, z = c.z + s.z;
      // Facing the table: the back of the chair is on the side away from it.
      final a = atan2(sx, s.z);
      final seat = state == TableState.free ? 0xFFCBD5E1 : color;
      solids.add(Solid(rect(x, z, 0.46, 0.46, a), 0.42, 0.5, seat));
      solids.add(Solid(rect(x + sin(a) * 0.2, z + cos(a) * 0.2, 0.46, 0.07, a), 0.5, 1.0, seat));
      solids.add(Solid(rect(x, z, 0.08, 0.08), 0, 0.42, metal));
    }
    pins.add(Pin(Vec3(c.x, 1.55, c.z), table: t));
  }
  for (final m in floor.markers) {
    final c = cellCenter(m.x, m.y, m.w, m.h, cols: size.cols, rows: size.rows, rtl: rtl);
    final w = m.w.toDouble(), d = m.h.toDouble();
    switch (m.type) {
      case 'kitchen':
        solids.add(Solid(rect(c.x, c.z, w * 0.92, d * 0.92), 0, 1.0, steel));
        solids.add(Solid(rect(c.x, c.z, w * 0.92, d * 0.92), 1.0, 1.06, metal));
      case 'cashier':
        solids.add(Solid(rect(c.x, c.z, w * 0.9, d * 0.7), 0, 1.0, primary));
        solids.add(Solid(rect(c.x, c.z, w * 0.94, d * 0.76), 1.0, 1.06, wall));
      case 'bar':
        solids.add(Solid(rect(c.x, c.z, w * 0.96, d * 0.7), 0, 1.05, wood));
        solids.add(Solid(rect(c.x, c.z, w, d * 0.8), 1.05, 1.12, metal));
      case 'restroom':
        solids.add(Solid(rect(c.x, c.z, w * 0.94, d * 0.94), 0, 2.2, wall));
      case 'entrance':
        decals.add(Decal(rect(c.x, c.z, w * 0.9, d * 0.9), primary));
      case 'plant':
        solids.add(Solid(circle(c.x, c.z, 0.28, 10), 0, 0.45, pot));
        solids.add(Solid(circle(c.x, c.z, 0.45, 8), 0.45, 1.3, leaf));
      default:
        solids.add(Solid(rect(c.x, c.z, w * 0.9, d * 0.9), 0, 0.6, wall));
    }
    final top = switch (m.type) { 'restroom' => 2.7, 'entrance' => 0.9, 'plant' => 1.7, _ => 1.6 };
    if (m.type != 'plant' || (m.label ?? '').isNotEmpty) pins.add(Pin(Vec3(c.x, top, c.z), marker: m));
  }
  return FloorScene(size.cols, size.rows, solids, decals, pins);
}
