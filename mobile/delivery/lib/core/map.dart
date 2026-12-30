import 'package:flutter_map/flutter_map.dart';
import 'package:geolocator/geolocator.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

import 'theme.dart';
import 'widgets.dart';

/// The street map: OpenStreetMap tiles, or whatever the shop's settings name.
class StreetMap extends StatelessWidget {
  const StreetMap({super.key, required this.tiles, this.controller, required this.center, this.zoom = 15, this.children = const [], this.onMove, this.interactive = true, this.fit, this.onReady});
  final String tiles;
  final MapController? controller;
  final LatLng center;
  final double zoom;
  final List<Widget> children;
  final void Function(LatLng center, bool byHand)? onMove;
  final bool interactive;
  final CameraFit? fit;
  final VoidCallback? onReady;

  /// Turns the day tiles into a warm night map.
  static const _night = ColorFilter.matrix([-.62, -.2, -.1, 0, 235, -.2, -.58, -.1, 0, 222, -.2, -.2, -.44, 0, 210, 0, 0, 0, 1, 0]);

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Directionality(
      textDirection: TextDirection.ltr,
      child: FlutterMap(
        mapController: controller,
        options: MapOptions(
          initialCenter: center,
          initialZoom: zoom,
          initialCameraFit: fit,
          onMapReady: onReady,
          minZoom: 4,
          maxZoom: 18.5,
          backgroundColor: context.c.sunken,
          interactionOptions: InteractionOptions(flags: interactive ? InteractiveFlag.all & ~InteractiveFlag.rotate : InteractiveFlag.none),
          onPositionChanged: (camera, byHand) => onMove?.call(camera.center, byHand),
        ),
        children: [
          TileLayer(
            urlTemplate: tiles,
            userAgentPackageName: 'iq.qalaa.delivery',
            tileBuilder: dark ? (_, tile, _) => ColorFiltered(colorFilter: _night, child: tile) : null,
          ),
          ...children,
          Align(
            alignment: Alignment.bottomLeft,
            child: Container(
              margin: const EdgeInsets.all(4),
              padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
              color: context.c.surface.withValues(alpha: .75),
              child: Text('© OpenStreetMap', style: TextStyle(fontSize: 9, color: context.c.muted)),
            ),
          ),
        ],
      ),
    );
  }
}

Marker artMarker(LatLng at, String art, {double size = 46, Color? color}) => Marker(
      point: at,
      width: size,
      height: size,
      child: Builder(
        builder: (context) => Container(
          padding: const EdgeInsets.all(6),
          decoration: BoxDecoration(color: context.c.surface, shape: BoxShape.circle, border: Border.all(color: color ?? context.c.brand, width: 2.5), boxShadow: [BoxShadow(color: context.c.shadow, blurRadius: 10, offset: const Offset(0, 3))]),
          child: Art(art, size: size - 18, color: color),
        ),
      ),
    );

/// Where the phone is, after asking; null when it may not or cannot say.
Future<LatLng?> whereAmI({bool ask = true}) async {
  try {
    if (!await Geolocator.isLocationServiceEnabled()) return null;
    var allowed = await Geolocator.checkPermission();
    if (allowed == LocationPermission.denied && ask) allowed = await Geolocator.requestPermission();
    if (allowed == LocationPermission.denied || allowed == LocationPermission.deniedForever) return null;
    final p = await Geolocator.getCurrentPosition(locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 12)));
    return LatLng(p.latitude, p.longitude);
  } catch (_) {
    return null;
  }
}
