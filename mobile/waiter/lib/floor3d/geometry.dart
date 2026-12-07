import 'dart:math';

/// Pure geometry of the 3D floor (the same rules as resources/js/three/layout.js), so it is easy to test.
/// One grid cell is one world unit; x runs from the inline start (mirrored in Arabic), z away from the viewer.

class Vec3 {
  const Vec3(this.x, this.y, this.z);
  final double x, y, z;
  Vec3 operator +(Vec3 o) => Vec3(x + o.x, y + o.y, z + o.z);
  Vec3 operator -(Vec3 o) => Vec3(x - o.x, y - o.y, z - o.z);
  Vec3 operator *(double k) => Vec3(x * k, y * k, z * k);
  double dot(Vec3 o) => x * o.x + y * o.y + z * o.z;
  Vec3 cross(Vec3 o) => Vec3(y * o.z - z * o.y, z * o.x - x * o.z, x * o.y - y * o.x);
  double get length => sqrt(dot(this));
  Vec3 get unit => length == 0 ? this : this * (1 / length);
  @override
  String toString() => 'Vec3($x, $y, $z)';
}

/// The world centre (x, z) of a box on the grid, with the plan centred on the origin.
({double x, double z}) cellCenter(int x, int y, int w, int h, {required int cols, required int rows, bool rtl = false}) {
  final gx = x + w / 2;
  return (x: (rtl ? cols - gx : gx) - cols / 2, z: y + h / 2 - rows / 2);
}

/// Where the chairs of a table go, relative to its centre; angle points from the chair to the table.
List<({double x, double z, double angle})> chairSpots(String shape, int seats, double w, double h, [double gap = 0.5]) {
  final n = seats.clamp(0, 24);
  if (n == 0) return [];
  if (shape == 'round') {
    final r = min(w, h) * 0.4 + gap;
    return [
      for (var i = 0; i < n; i++)
        (x: sin(i / n * 2 * pi + pi / n) * r, z: cos(i / n * 2 * pi + pi / n) * r, angle: i / n * 2 * pi + pi / n + pi),
    ];
  }
  final tw = w * 0.8, th = h * 0.8;
  final lens = [tw, tw, th, th];
  final counts = [0, 0, 0, 0];
  for (var i = 0; i < n; i++) {
    var best = 0;
    for (var s = 1; s < 4; s++) {
      if (lens[s] / (counts[s] + 1) > lens[best] / (counts[best] + 1)) best = s;
    }
    counts[best]++;
  }
  final spots = <({double x, double z, double angle})>[];
  for (var s = 0; s < 4; s++) {
    for (var i = 0; i < counts[s]; i++) {
      final t = (i + 1) / (counts[s] + 1);
      spots.add(switch (s) {
        0 => (x: (t - 0.5) * tw, z: th / 2 + gap, angle: pi),
        1 => (x: (0.5 - t) * tw, z: -th / 2 - gap, angle: 0.0),
        2 => (x: -tw / 2 - gap, z: (0.5 - t) * th, angle: pi / 2),
        _ => (x: tw / 2 + gap, z: (t - 0.5) * th, angle: -pi / 2),
      });
    }
  }
  return spots;
}

/// How far a camera with this vertical field of view must be to see a width × depth area.
double fitDistance(double width, double depth, {double fovDeg = 40, double aspect = 1.5, double margin = 1.15}) {
  final half = tan(fovDeg * pi / 180 / 2);
  return max(depth * margin / 2 / half, width * margin / 2 / half / max(aspect, 0.1));
}

double easeInOut(double t) => t < 0.5 ? 4 * t * t * t : 1 - pow(-2 * t + 2, 3) / 2;
double lerp(double a, double b, double t) => a + (b - a) * t;

/// A camera that orbits a target: yaw around the up axis, pitch above the floor, distance.
class OrbitCamera {
  const OrbitCamera({this.yaw = 0, this.pitch = 0.9, this.distance = 20, this.target = const Vec3(0, 0, 0), this.fovDeg = 40});

  final double yaw, pitch, distance, fovDeg;
  final Vec3 target;

  static const minPitch = 0.35, maxPitch = 1.45;

  OrbitCamera copyWith({double? yaw, double? pitch, double? distance, Vec3? target}) => OrbitCamera(
        yaw: yaw ?? this.yaw,
        pitch: (pitch ?? this.pitch).clamp(minPitch, maxPitch),
        distance: distance ?? this.distance,
        target: target ?? this.target,
        fovDeg: fovDeg,
      );

  OrbitCamera lerpTo(OrbitCamera b, double t) => OrbitCamera(
        yaw: lerp(yaw, b.yaw, t),
        pitch: lerp(pitch, b.pitch, t),
        distance: lerp(distance, b.distance, t),
        target: Vec3(lerp(target.x, b.target.x, t), lerp(target.y, b.target.y, t), lerp(target.z, b.target.z, t)),
        fovDeg: fovDeg,
      );

  Vec3 get eye => target + Vec3(cos(pitch) * sin(yaw), sin(pitch), cos(pitch) * cos(yaw)) * distance;

  /// Projects a world point to the screen; null when it is behind the camera.
  /// Returns the screen point, its depth (distance along the view) and the size of one world unit there.
  ({double x, double y, double depth, double scale})? project(Vec3 p, double width, double height) {
    final e = eye;
    final forward = (target - e).unit;
    final right = forward.cross(const Vec3(0, 1, 0)).unit;
    final up = right.cross(forward);
    final d = p - e;
    final z = d.dot(forward);
    if (z < 0.1) return null;
    final focal = height / 2 / tan(fovDeg * pi / 180 / 2);
    return (x: width / 2 + d.dot(right) * focal / z, y: height / 2 - d.dot(up) * focal / z, depth: z, scale: focal / z);
  }
}

/// True when the point is inside the polygon (screen points).
bool insidePolygon(List<({double x, double y})> poly, double px, double py) {
  var inside = false;
  for (var i = 0, j = poly.length - 1; i < poly.length; j = i++) {
    final a = poly[i], b = poly[j];
    if ((a.y > py) != (b.y > py) && px < (b.x - a.x) * (py - a.y) / (b.y - a.y) + a.x) inside = !inside;
  }
  return inside;
}
