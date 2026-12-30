import 'package:flutter/services.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/map.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'home.dart';
import 'state.dart';

/// The sheet behind the address at the top: the saved places, or a new one.
Future<void> pickAddress(BuildContext context) async {
  final shop = context.readShop;
  if (shop.addresses.isEmpty) {
    await go<void>(context, AddressPage(address: shop.guestSpot));
    return;
  }
  await sheet<void>(
    context,
    (sheetContext) => ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(20, 8, 20, 24), children: [
      const Text('وين نوصلك؟', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
      const SizedBox(height: 14),
      for (final a in shop.addresses)
        Padding(
          padding: const EdgeInsets.only(bottom: 10),
          child: AddressTile(
            a,
            on: a.id == shop.address?.id,
            onTap: () {
              Navigator.pop(sheetContext);
              shop.pickAddress(a);
            },
          ),
        ),
      QuietButton('عنوان جديد', icon: Icons.add_location_alt_outlined, color: context.c.brand, onTap: () {
        Navigator.pop(sheetContext);
        go<void>(context, const AddressPage());
      }),
    ]),
  );
}

class AddressTile extends StatelessWidget {
  const AddressTile(this.address, {super.key, this.on = false, this.onTap, this.trailing});
  final Address address;
  final bool on;
  final VoidCallback? onTap;
  final Widget? trailing;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Pressable(
      onTap: onTap,
      child: AnimatedContainer(
        duration: const Duration(milliseconds: 200),
        padding: const EdgeInsets.all(13),
        decoration: BoxDecoration(color: on ? c.brandSoft : c.surface, borderRadius: BorderRadius.circular(18), border: Border.all(color: on ? c.brand : c.line)),
        child: Row(children: [
          Art(address.art, size: 40),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(address.label, style: const TextStyle(fontWeight: FontWeight.w700)),
              Text(address.full, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.muted, fontSize: 13)),
              if (address.at == null) Text('بدون نقطة على الخريطة', style: TextStyle(color: c.goldInk, fontSize: 12.5, fontWeight: FontWeight.w600)),
            ]),
          ),
          trailing ?? (on ? Icon(Icons.check_circle_rounded, color: c.brand) : const SizedBox()),
        ]),
      ),
    );
  }
}

/// Pin on the map first, then the details a driver asks for.
class AddressPage extends StatefulWidget {
  const AddressPage({super.key, this.address});
  final Address? address;
  @override
  State<AddressPage> createState() => _AddressPageState();
}

class _AddressPageState extends State<AddressPage> {
  late LatLng? _at = widget.address?.at;
  late String _label = widget.address == null || widget.address!.id == 0 && widget.address!.label.isEmpty ? _free : const ['البيت', 'الشغل'].contains(Address.plain(widget.address!.label)) ? Address.plain(widget.address!.label) : widget.address!.label;

  /// The first kind of place with no address yet.
  String get _free => const ['البيت', 'الشغل'].where((k) => !context.readShop.addresses.any((a) => Address.plain(a.label) == k)).firstOrNull ?? 'غيره';
  late final _area = TextEditingController(text: widget.address?.area);
  late final _details = TextEditingController(text: widget.address?.details);
  late final _other = TextEditingController(text: const ['البيت', 'الشغل', 'غيره'].contains(_label) ? '' : _label);
  bool _busy = false;
  String? _missing;

  @override
  void dispose() {
    _area.dispose();
    _details.dispose();
    _other.dispose();
    super.dispose();
  }

  Future<void> _map() async {
    final at = await go<LatLng>(context, MapPickerPage(start: _at));
    if (at != null) setState(() => _at = at);
  }

  Future<void> _save() async {
    if (_details.text.trim().length < 3) {
      setState(() => _missing = 'اكتب شارع أو رقم الدار أو نقطة دالة');
      return;
    }
    setState(() => _busy = true);
    final own = widget.address?.label;
    final label = _label == 'غيره' || !const ['البيت', 'الشغل'].contains(_label) ? (_other.text.trim().isEmpty ? 'عنوان ثاني' : _other.text.trim()) : own != null && own.startsWith('$_label ') ? own : _label;
    try {
      final id = widget.address?.id;
      await context.readShop.saveAddress(id == 0 ? null : id, {'label': label, 'area': _area.text.trim().isEmpty ? null : _area.text.trim(), 'details': _details.text.trim(), 'lat': _at?.latitude, 'lng': _at?.longitude});
      if (mounted) Navigator.pop(context);
    } on ApiError catch (e) {
      if (mounted) toast(context, e.message, bad: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final kind = const ['البيت', 'الشغل'].contains(_label) ? _label : 'غيره';
    return Scaffold(
      appBar: AppBar(title: Text(widget.address == null ? 'عنوان جديد' : 'تعديل العنوان')),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 24), children: [
        Pressable(
          label: 'حدد المكان على الخريطة',
          onTap: _map,
          child: ClipRRect(
            borderRadius: BorderRadius.circular(24),
            child: SizedBox(
              height: 190,
              child: _at == null
                  ? Container(
                      color: c.sunken,
                      child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                        const Floating(child: Art('map', size: 82)),
                        const SizedBox(height: 8),
                        Text('حدد مكانك على الخريطة', style: TextStyle(fontWeight: FontWeight.w700, color: c.brand)),
                        Text('حتى يوصلك السايق بدون ما يتصل', style: TextStyle(color: c.muted, fontSize: 13)),
                      ]),
                    )
                  : AbsorbPointer(
                      child: Stack(children: [
                        StreetMap(key: ValueKey(_at), tiles: context.shop.mapTiles, center: _at!, zoom: 16, interactive: false, children: [MarkerLayer(markers: [Marker(point: _at!, width: 48, height: 48, alignment: Alignment.topCenter, child: const Art('pin', size: 48))])]),
                        const PositionedDirectional(start: 10, bottom: 10, child: Tag('تغيير المكان', color: Color(0xFF11183A), solid: true)),
                      ]),
                    ),
            ),
          ),
        ),
        const SizedBox(height: 20),
        Row(children: [
          for (final (i, (label, art)) in const [('البيت', 'house'), ('الشغل', 'office'), ('غيره', 'pin')].indexed) ...[
            if (i > 0) const SizedBox(width: 10),
            Expanded(
              child: Pressable(
                haptic: true,
                onTap: () => setState(() => _label = label),
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 180),
                  padding: const EdgeInsets.symmetric(vertical: 10),
                  decoration: BoxDecoration(color: kind == label ? c.brandSoft : c.surface, borderRadius: BorderRadius.circular(18), border: Border.all(color: kind == label ? c.brand : c.line, width: kind == label ? 1.8 : 1)),
                  child: Column(children: [Art(art, size: 36), const SizedBox(height: 4), Text(label, style: const TextStyle(fontWeight: FontWeight.w600))]),
                ),
              ),
            ),
          ],
        ]),
        if (kind == 'غيره') ...[const SizedBox(height: 14), TextField(controller: _other, maxLength: 40, decoration: const InputDecoration(labelText: 'اسم المكان', hintText: 'مثلاً: بيت أهلي', counterText: ''))],
        const SizedBox(height: 14),
        TextField(controller: _area, maxLength: 80, textInputAction: TextInputAction.next, decoration: const InputDecoration(labelText: 'المنطقة أو الحي', counterText: '')),
        const SizedBox(height: 14),
        TextField(controller: _details, maxLength: 300, minLines: 2, maxLines: 4, onChanged: (_) => _missing == null ? null : setState(() => _missing = null), decoration: InputDecoration(labelText: 'الشارع والدار ونقطة دالة', hintText: 'زقاق 12، دار 8، قرب الجامع', counterText: '', errorText: _missing, alignLabelWithHint: true)),
        const SizedBox(height: 24),
        MainButton('احفظ العنوان', busy: _busy, onTap: _save),
      ]),
    );
  }
}

/// The map moves under a fixed pin, which lifts while the hand is down.
class MapPickerPage extends StatefulWidget {
  const MapPickerPage({super.key, this.start, this.title = 'حدد المكان', this.tiles, this.find});
  final LatLng? start;
  final String title;

  /// Given where there is no shop to ask (the partners' app).
  final String? tiles;

  /// Go to where the phone is when it opens; by itself only without a [start].
  final bool? find;
  @override
  State<MapPickerPage> createState() => _MapPickerPageState();
}

class _MapPickerPageState extends State<MapPickerPage> {
  final _map = MapController();
  late LatLng _at = widget.start ?? context.readShop.address?.at ?? context.readShop.center;
  bool _held = false, _finding = false;

  @override
  void initState() {
    super.initState();
    if (widget.find ?? widget.start == null) WidgetsBinding.instance.addPostFrameCallback((_) => _find(quiet: true));
  }

  @override
  void dispose() {
    _map.dispose();
    super.dispose();
  }

  Future<void> _find({bool quiet = false}) async {
    setState(() => _finding = true);
    final here = await whereAmI();
    if (!mounted) return;
    setState(() => _finding = false);
    if (here != null) {
      _map.move(here, 17);
      setState(() => _at = here);
      HapticFeedback.lightImpact();
    } else if (!quiet) {
      toast(context, 'ما كدرنا نعرف مكانك. فعل الموقع بالموبايل أو حرك الخريطة بإيدك.', bad: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Scaffold(
      body: Stack(children: [
        Positioned.fill(
          child: Listener(
            onPointerDown: (_) => setState(() => _held = true),
            onPointerUp: (_) => setState(() => _held = false),
            onPointerCancel: (_) => setState(() => _held = false),
            child: StreetMap(tiles: widget.tiles ?? context.shop.mapTiles, controller: _map, center: _at, zoom: 16, onMove: (at, _) => _at = at),
          ),
        ),
        IgnorePointer(
          child: Center(
            child: Transform.translate(
              offset: const Offset(0, -29),
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                AnimatedSlide(offset: Offset(0, _held ? -.25 : 0), duration: const Duration(milliseconds: 180), curve: Curves.easeOutBack, child: const Art('pin', size: 58)),
              ]),
            ),
          ),
        ),
        IgnorePointer(child: Center(child: AnimatedContainer(duration: const Duration(milliseconds: 180), width: _held ? 16 : 9, height: _held ? 7 : 4, decoration: BoxDecoration(color: Colors.black38, borderRadius: BorderRadius.circular(9))))),
        PositionedDirectional(top: MediaQuery.paddingOf(context).top + 10, start: 16, child: RoundButton(Icons.arrow_back_rounded, label: 'رجوع', shadow: true, onTap: () => Navigator.pop(context))),
        PositionedDirectional(
          bottom: 0,
          start: 0,
          end: 0,
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Padding(
              padding: const EdgeInsets.all(16),
              child: _finding ? Container(width: 52, height: 52, padding: const EdgeInsets.all(14), decoration: BoxDecoration(color: c.surface, shape: BoxShape.circle), child: CircularProgressIndicator(strokeWidth: 2.5, color: c.brand)) : RoundButton(Icons.my_location_rounded, label: 'مكاني هسه', size: 52, color: c.brand, shadow: true, onTap: _find),
            ),
            Container(
              width: double.infinity,
              padding: EdgeInsets.fromLTRB(20, 18, 20, 16 + MediaQuery.paddingOf(context).bottom),
              decoration: BoxDecoration(color: c.surface, borderRadius: const BorderRadius.vertical(top: Radius.circular(28))),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(widget.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
                Text('حرك الخريطة حتى توقف العلامة على الباب بالضبط.', style: TextStyle(color: c.muted)),
                const SizedBox(height: 14),
                MainButton('أكد المكان', onTap: () => Navigator.pop(context, _at)),
              ]),
            ),
          ]),
        ),
      ]),
    );
  }
}

/// All saved places, to change or delete.
class AddressesPage extends StatelessWidget {
  const AddressesPage({super.key});
  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    return Scaffold(
      appBar: AppBar(title: const Text('عناويني')),
      body: shop.addresses.isEmpty
          ? Blank(art: 'house', title: 'ما عندك عناوين بعد', text: 'احفظ بيتك وشغلك حتى تطلب بضغطة.', action: 'عنوان جديد', onAction: () => go<void>(context, const AddressPage()))
          : ListView(padding: const EdgeInsets.all(20), children: [
              for (final (i, a) in shop.addresses.indexed)
                Rise(
                  key: ValueKey(a.id),
                  index: i,
                  child: Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: AddressTile(
                      a,
                      onTap: () => go<void>(context, AddressPage(address: a)),
                      trailing: IconButton(
                        tooltip: 'احذف العنوان',
                        icon: Icon(Icons.delete_outline_rounded, color: context.c.muted),
                        onPressed: () async {
                          if (!await confirm(context, 'تحذف عنوان ${a.label}؟', yes: 'احذف', bad: true)) return;
                          try {
                            await shop.deleteAddress(a.id);
                          } on ApiError catch (e) {
                            if (context.mounted) toast(context, e.message, bad: true);
                          }
                        },
                      ),
                    ),
                  ),
                ),
              QuietButton('عنوان جديد', icon: Icons.add_location_alt_outlined, color: context.c.brand, onTap: () => go<void>(context, const AddressPage())),
            ]),
    );
  }
}
