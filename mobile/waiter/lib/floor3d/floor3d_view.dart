import 'dart:math';

import 'package:material_ui/material_ui.dart';

import '../models.dart';
import '../money.dart';
import '../strings.dart';
import 'geometry.dart';
import 'scene.dart';

/// Keys of the parts a guided tour points at.
class Floor3DKeys {
  final stage = GlobalKey(debugLabel: 'stage');
  final controls = GlobalKey(debugLabel: 'controls');
  final legend = GlobalKey(debugLabel: 'legend');
}

/// A floor in 3D: tables with their chairs coloured by their bill, points of interest,
/// and a pin above each table. Drag to turn, pinch to zoom, tap a table to open it.
class Floor3DView extends StatefulWidget {
  const Floor3DView({super.key, required this.floor, required this.bills, required this.onOpen, this.currency = 'IQD', this.decimals = 0, this.keys});
  final Floor floor;
  final List<OpenBill> bills;
  final void Function(DiningTable table) onOpen;
  final String currency;
  final int decimals;
  final Floor3DKeys? keys;

  @override
  State<Floor3DView> createState() => _Floor3DViewState();
}

class _Floor3DViewState extends State<Floor3DView> with TickerProviderStateMixin {
  late final AnimationController _pulse = AnimationController(vsync: this, duration: const Duration(milliseconds: 1400));
  late final AnimationController _fly = AnimationController(vsync: this, duration: const Duration(milliseconds: 650));
  OrbitCamera? _camera;
  OrbitCamera? _flyFrom, _flyTo;
  Size _size = Size.zero;
  double _startDistance = 0;
  Offset _lastFocal = Offset.zero;
  int? _floorId;

  @override
  void initState() {
    super.initState();
    _fly.addListener(() {
      if (_flyFrom != null && _flyTo != null) setState(() => _camera = _flyFrom!.lerpTo(_flyTo!, easeInOut(_fly.value)));
    });
  }

  @override
  void dispose() {
    _pulse.dispose();
    _fly.dispose();
    super.dispose();
  }

  OrbitCamera _home(Size size, FloorScene scene) {
    final aspect = size.width / max(size.height, 1);
    // A phone held upright sees the hall from its side, so the long side of the plan runs up the screen.
    final upright = aspect < 0.9 && scene.cols > scene.rows;
    final across = (upright ? scene.rows : scene.cols).toDouble(), along = (upright ? scene.cols : scene.rows).toDouble();
    final pitch = upright ? 1.02 : 0.92;
    final distance = fitDistance(across, along * sin(pitch) * 0.95, aspect: aspect, margin: 1.08);
    final yaw = upright ? pi / 2 : 0.0;
    // Looking a little nearer than the middle lifts the plan off the controls at the bottom.
    final shift = along * 0.07;
    return OrbitCamera(yaw: yaw, pitch: pitch, distance: distance.clamp(8, 60), target: Vec3(sin(yaw) * shift, 0, cos(yaw) * shift));
  }

  void _flyToCamera(OrbitCamera to) {
    _flyFrom = _camera;
    _flyTo = to;
    _fly.forward(from: 0);
  }

  double _maxDistance(FloorScene scene) => max(scene.cols, scene.rows) * 3.0;

  void _zoom(double factor, FloorScene scene) {
    final c = _camera!;
    _flyToCamera(c.copyWith(distance: (c.distance * factor).clamp(6, _maxDistance(scene))));
  }

  void _turn(double by) {
    final c = _camera!;
    _flyToCamera(c.copyWith(yaw: c.yaw + by));
  }

  DiningTable? _tableAt(Offset p, FloorScene scene) {
    final camera = _camera!;
    DiningTable? best;
    var bestDepth = double.infinity;
    for (final s in scene.solids.where((s) => s.tableId != null)) {
      final poly = <({double x, double y})>[];
      var depth = 0.0;
      for (final o in s.outline) {
        final q = camera.project(Vec3(o.x, s.y1, o.z), _size.width, _size.height);
        if (q == null) break;
        poly.add((x: q.x, y: q.y));
        depth += q.depth;
      }
      if (poly.length != s.outline.length) continue;
      // A little forgiveness around small tables for fingers.
      final center = camera.project(s.center, _size.width, _size.height);
      final near = center != null && (Offset(center.x, center.y) - p).distance < 26;
      if ((insidePolygon(poly, p.dx, p.dy) || near) && depth / poly.length < bestDepth) {
        bestDepth = depth / poly.length;
        best = widget.floor.tables.firstWhere((t) => t.id == s.tableId);
      }
    }
    return best;
  }

  @override
  Widget build(BuildContext context) {
    final rtl = Directionality.of(context) == TextDirection.rtl;
    final primary = Theme.of(context).colorScheme.primary;
    final scene = buildFloor(widget.floor, widget.bills, rtl: rtl, primary: primary.toARGB32());
    final anyReady = widget.floor.tables.any((t) => tableState(t.id, widget.bills) == TableState.ready);
    if (anyReady && !_pulse.isAnimating) _pulse.repeat(reverse: true);
    if (!anyReady && _pulse.isAnimating) _pulse.stop();

    return LayoutBuilder(
      builder: (context, box) {
        final size = Size(box.maxWidth, box.maxHeight);
        if (_camera == null || _floorId != widget.floor.id || _size == Size.zero) {
          _camera = _home(size, scene);
          _floorId = widget.floor.id;
        }
        _size = size;
        final camera = _camera!;
        final pins = <({double depth, Widget child})>[];
        for (final pin in scene.pins) {
          final q = camera.project(pin.at, size.width, size.height);
          if (q == null || q.x < -60 || q.x > size.width + 60 || q.y < -20 || q.y > size.height + 60) continue;
          pins.add((
            depth: q.depth,
            child: Positioned(
              left: q.x,
              top: q.y,
              child: FractionalTranslation(
                translation: const Offset(-0.5, -1),
                // Pins shrink with distance so a full hall stays readable.
                child: Transform.scale(
                  scale: (q.scale / 42).clamp(0.62, 1.0),
                  alignment: Alignment.bottomCenter,
                  child: pin.table != null ? _tablePin(pin.table!) : _markerPin(pin.marker!),
                ),
              ),
            ),
          ));
        }
        pins.sort((a, b) => b.depth.compareTo(a.depth));

        // The whole stage turns and zooms, also when a finger starts on a pin.
        return GestureDetector(
          key: widget.keys?.stage,
          behavior: HitTestBehavior.opaque,
          onScaleStart: (d) {
            _fly.stop();
            _startDistance = _camera!.distance;
            _lastFocal = d.focalPoint;
          },
          onScaleUpdate: (d) {
            final delta = d.focalPoint - _lastFocal;
            _lastFocal = d.focalPoint;
            setState(() {
              var c = _camera!.copyWith(yaw: _camera!.yaw - delta.dx * 0.008, pitch: _camera!.pitch + delta.dy * 0.005);
              if (d.pointerCount > 1) c = c.copyWith(distance: (_startDistance / d.scale).clamp(6, _maxDistance(scene)));
              _camera = c;
            });
          },
          onTapUp: (d) {
            final t = _tableAt(d.localPosition, scene);
            if (t != null) widget.onOpen(t);
          },
          onDoubleTap: () => _flyToCamera(_home(size, scene)),
          child: Stack(
            children: [
              Positioned.fill(
                child: AnimatedBuilder(
                  animation: _pulse,
                  builder: (context, _) => CustomPaint(
                    painter: FloorPainter(scene, camera, pulse: _pulse.value, primary: primary),
                  ),
                ),
              ),
              for (final p in pins) p.child,
              PositionedDirectional(
                end: 10,
                bottom: 10,
                child: Card(
                  key: widget.keys?.controls,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      for (final b in <(String, IconData, VoidCallback)>[
                        ('zoom_in', Icons.add, () => _zoom(0.75, scene)),
                        ('zoom_out', Icons.remove, () => _zoom(1.33, scene)),
                        ('turn', Icons.rotate_90_degrees_ccw, () => _turn(pi / 4)),
                        ('recenter', Icons.center_focus_strong_outlined, () => _flyToCamera(_home(size, scene))),
                      ])
                        IconButton(tooltip: tr(b.$1), icon: Icon(b.$2, size: 20), visualDensity: VisualDensity.compact, onPressed: b.$3),
                    ],
                  ),
                ),
              ),
              PositionedDirectional(start: 10, top: 10, child: _legend(context)),
            ],
          ),
        );
      },
    );
  }

  Widget _legend(BuildContext context) {
    Widget item(TableState s, String key) => Padding(
      padding: const EdgeInsetsDirectional.only(end: 10),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 10,
            height: 10,
            decoration: BoxDecoration(color: Color(stateColors[s]!), shape: BoxShape.circle),
          ),
          const SizedBox(width: 6),
          Text(tr(key), style: const TextStyle(fontSize: 12)),
        ],
      ),
    );
    return Card(
      key: widget.keys?.legend,
      child: Padding(
        padding: const EdgeInsetsDirectional.fromSTEB(10, 6, 0, 6),
        child: Wrap(
          runSpacing: 4,
          children: [item(TableState.free, 'free'), item(TableState.busy, 'busy'), item(TableState.unsent, 'not_sent'), item(TableState.ready, 'ready')],
        ),
      ),
    );
  }

  Widget _tablePin(DiningTable t) {
    final state = tableState(t.id, widget.bills);
    final color = Color(stateColors[state]!);
    final total = widget.bills.where((b) => b.tableId == t.id).fold(0, (s, b) => s + b.total);
    final line = switch (state) {
      TableState.free => '',
      TableState.ready => tr('ready'),
      _ => formatMoney(total, decimals: widget.decimals, currency: widget.currency),
    };
    Widget chip = Material(
      color: Colors.white,
      elevation: 3,
      shadowColor: Colors.black26,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(10),
        side: BorderSide(color: color, width: state == TableState.free ? 1 : 2),
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(10),
        onTap: () => widget.onOpen(t),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(
                    width: 8,
                    height: 8,
                    decoration: BoxDecoration(color: color, shape: BoxShape.circle),
                  ),
                  const SizedBox(width: 5),
                  Text(
                    t.name,
                    style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: state == TableState.free ? null : color),
                  ),
                ],
              ),
              if (state != TableState.free)
                Text(
                  line,
                  style: TextStyle(
                    fontSize: 11,
                    color: state == TableState.ready ? color : const Color(0xFF64748B),
                    fontWeight: state == TableState.ready ? FontWeight.w700 : null,
                  ),
                ),
            ],
          ),
        ),
      ),
    );
    if (state == TableState.ready) {
      chip = AnimatedBuilder(
        animation: _pulse,
        builder: (_, child) => Transform.scale(scale: 1 + _pulse.value * 0.08, child: child),
        child: chip,
      );
    }
    // A short stem down to the table.
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        chip,
        Container(width: 2, height: 10, color: color.withValues(alpha: 0.6)),
      ],
    );
  }

  Widget _markerPin(FloorMarker m) {
    final label = (m.label ?? '').isNotEmpty ? m.label! : tr('marker_${m.type}');
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
      decoration: BoxDecoration(color: const Color(0xE61E293B), borderRadius: BorderRadius.circular(20)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(markerIcon(m.type), size: 13, color: Colors.white),
          const SizedBox(width: 4),
          Text(
            label,
            style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w600),
          ),
        ],
      ),
    );
  }
}

IconData markerIcon(String type) => switch (type) {
  'kitchen' => Icons.soup_kitchen_outlined,
  'cashier' => Icons.point_of_sale_outlined,
  'bar' => Icons.local_bar_outlined,
  'restroom' => Icons.wc_outlined,
  'entrance' => Icons.door_front_door_outlined,
  'plant' => Icons.local_florist_outlined,
  _ => Icons.place_outlined,
};

/// Draws the floor: planks and grid, state rings, then every visible face far to near.
class FloorPainter extends CustomPainter {
  FloorPainter(this.scene, this.camera, {this.pulse = 0, this.primary = const Color(0xFF4F46E5)});
  final FloorScene scene;
  final OrbitCamera camera;
  final double pulse;
  final Color primary;

  static final light = const Vec3(-0.35, 1, 0.45).unit;

  @override
  void paint(Canvas canvas, Size size) {
    final rect = Offset.zero & size;
    canvas.drawRect(
      rect,
      Paint()
        ..shader = const LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [Color(0xFFE9EEF5), Color(0xFFF8FAFC)],
        ).createShader(rect),
    );
    final eye = camera.eye;
    final w = scene.cols / 2, d = scene.rows / 2;

    Path? path(List<Vec3> pts) {
      final out = Path();
      for (var i = 0; i < pts.length; i++) {
        final q = camera.project(pts[i], size.width, size.height);
        if (q == null) return null;
        i == 0 ? out.moveTo(q.x, q.y) : out.lineTo(q.x, q.y);
      }
      return out..close();
    }

    // Floor slab, its edge, then planks.
    final floorPts = [Vec3(-w, 0, -d), Vec3(w, 0, -d), Vec3(w, 0, d), Vec3(-w, 0, d)];
    final floor = _clippedPath(floorPts, size);
    if (floor != null) {
      canvas.drawPath(
        floor.shift(const Offset(0, 6)),
        Paint()
          ..color = const Color(0x22000000)
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 10),
      );
      canvas.drawPath(floor, Paint()..color = const Color(0xFFF4EFE8));
      canvas.save();
      canvas.clipPath(floor);
      final grid = Paint()
        ..color = const Color(0x16000000)
        ..strokeWidth = 1;
      for (var x = -w; x <= w; x += 1) {
        _line(canvas, Vec3(x, 0, -d), Vec3(x, 0, d), size, grid);
      }
      for (var z = -d; z <= d; z += 1) {
        _line(canvas, Vec3(-w, 0, z), Vec3(w, 0, z), size, grid);
      }
      canvas.restore();
      canvas.drawPath(
        floor,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.5
          ..color = const Color(0x33000000),
      );
    }

    // Decals on the floor: state rings (ready ones breathe) and mats.
    for (final dc in scene.decals) {
      final p = path([for (final o in dc.outline) Vec3(o.x, 0.005, o.z)]);
      if (p == null) continue;
      final color = Color(dc.color);
      final ready = dc.color == stateColors[TableState.ready];
      final alpha = dc.tableId == null ? 0.35 : (ready ? 0.14 + pulse * 0.22 : (dc.color == stateColors[TableState.free] ? 0.06 : 0.12));
      canvas.drawPath(p, Paint()..color = color.withValues(alpha: alpha));
      if (dc.tableId != null) {
        canvas.drawPath(
          p,
          Paint()
            ..style = PaintingStyle.stroke
            ..strokeWidth = ready ? 2 + pulse * 2 : 1.5
            ..color = color.withValues(alpha: ready ? 0.9 : 0.45),
        );
      }
    }

    // Soft contact shadows under every solid that stands on the floor.
    final shadow = Paint()
      ..color = const Color(0x1F000000)
      ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 4);
    for (final s in scene.solids.where((s) => s.y0 == 0)) {
      final p = path([for (final o in s.outline) Vec3(o.x + 0.06, 0.01, o.z + 0.06)]);
      if (p != null) canvas.drawPath(p, shadow);
    }
    for (final s in scene.solids.where((s) => s.tableId != null)) {
      final p = path([for (final o in s.outline) Vec3(o.x + 0.12, 0.01, o.z + 0.12)]);
      if (p != null) canvas.drawPath(p, shadow);
    }

    // Faces of the solids, far to near (painter's algorithm), shaded by a fixed light.
    final faces = <({double depth, List<Vec3> pts, Color color})>[];
    for (final s in scene.solids) {
      final o = s.outline;
      final cx = o.fold(0.0, (a, p) => a + p.x) / o.length, cz = o.fold(0.0, (a, p) => a + p.z) / o.length;
      final top = [for (final p in o) Vec3(p.x, s.y1, p.z)];
      void add(List<Vec3> pts, Vec3 normal) {
        final center = pts.fold(const Vec3(0, 0, 0), (a, p) => a + p) * (1 / pts.length);
        if (normal.dot(eye - center) <= 0) return;
        final shade = 0.62 + 0.38 * max(0.0, normal.dot(light));
        faces.add((depth: (center - eye).length, pts: pts, color: _shade(Color(s.color), shade)));
      }

      if (eye.y > s.y1) add(top, const Vec3(0, 1, 0));
      for (var i = 0; i < o.length; i++) {
        final a = o[i], b = o[(i + 1) % o.length];
        final mx = (a.x + b.x) / 2 - cx, mz = (a.z + b.z) / 2 - cz;
        add([Vec3(a.x, s.y0, a.z), Vec3(b.x, s.y0, b.z), Vec3(b.x, s.y1, b.z), Vec3(a.x, s.y1, a.z)], Vec3(mx, 0, mz).unit);
      }
    }
    faces.sort((a, b) => b.depth.compareTo(a.depth));
    final edge = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 0.6
      ..color = const Color(0x1A000000);
    for (final f in faces) {
      final p = path(f.pts);
      if (p == null) continue;
      canvas.drawPath(p, Paint()..color = f.color);
      canvas.drawPath(p, edge);
    }
  }

  static Color _shade(Color c, double k) =>
      Color.fromARGB(255, (c.r * 255 * k).round().clamp(0, 255), (c.g * 255 * k).round().clamp(0, 255), (c.b * 255 * k).round().clamp(0, 255));

  void _line(Canvas canvas, Vec3 a, Vec3 b, Size size, Paint paint) {
    final pa = camera.project(a, size.width, size.height), pb = camera.project(b, size.width, size.height);
    if (pa != null && pb != null) canvas.drawLine(Offset(pa.x, pa.y), Offset(pb.x, pb.y), paint);
  }

  /// The floor seen from close by: points behind the camera are cut at the near plane.
  Path? _clippedPath(List<Vec3> pts, Size size) {
    final eye = camera.eye;
    final forward = (camera.target - eye).unit;
    double depth(Vec3 p) => (p - eye).dot(forward);
    const near = 0.2;
    final kept = <Vec3>[];
    for (var i = 0; i < pts.length; i++) {
      final a = pts[i], b = pts[(i + 1) % pts.length];
      final da = depth(a), db = depth(b);
      if (da >= near) kept.add(a);
      if ((da >= near) != (db >= near)) kept.add(a + (b - a) * ((near - da) / (db - da)));
    }
    if (kept.length < 3) return null;
    final out = Path();
    for (var i = 0; i < kept.length; i++) {
      final q = camera.project(kept[i], size.width, size.height);
      if (q == null) continue;
      i == 0 ? out.moveTo(q.x, q.y) : out.lineTo(q.x, q.y);
    }
    return out..close();
  }

  @override
  bool shouldRepaint(FloorPainter old) => old.scene != scene || old.camera != camera || old.pulse != pulse;
}
