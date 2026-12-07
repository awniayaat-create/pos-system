import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../floor3d/floor3d_view.dart';
import '../floor3d/scene.dart';
import '../models.dart';
import '../money.dart';
import '../session.dart';
import '../sound.dart';
import '../strings.dart';
import '../theme.dart';
import '../tour.dart';
import 'language_button.dart';
import 'sound_sheet.dart';
import 'ticket.dart';

/// Tables of the register's floors in 3D or as tiles, coloured by their open bill. Refreshes every 15 seconds
/// and rings when food becomes ready.
class FloorScreen extends StatefulWidget {
  const FloorScreen({super.key, required this.session, required this.onSignedOut});
  final Session session;
  final VoidCallback onSignedOut;

  @override
  State<FloorScreen> createState() => _FloorScreenState();
}

class _FloorScreenState extends State<FloorScreen> {
  WaiterData? _data;
  List<OpenBill> _bills = [];
  String? _error;
  Timer? _timer;
  late String _view = widget.session.floorView;
  int _floorIndex = 0;
  final _keys = Floor3DKeys();
  final _viewKey = GlobalKey(debugLabel: 'view');
  bool _touring = false;

  Api get _api => widget.session.api!;

  @override
  void initState() {
    super.initState();
    _load();
    _timer = Timer.periodic(const Duration(seconds: 15), (_) => _refresh());
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _load([int? configId]) async {
    try {
      final data = await _api.waiter(configId ?? widget.session.configId);
      widget.session.configId = data.configId;
      final bills = data.configId > 0 ? await _api.floor(data.configId) : <OpenBill>[];
      sounds.setShop(data.sound);
      if (mounted) {
        if (_data?.configId == data.configId) _announceReady(bills);
        setState(() {
          _data = data;
          _bills = bills;
          _error = null;
          if (_floorIndex >= _floors(data).length) _floorIndex = 0;
        });
        _maybeTour();
      }
    } on ApiError catch (e) {
      _handle(e);
    }
  }

  List<Floor> _floors(WaiterData data) => data.floors.where((f) => f.tables.isNotEmpty).toList();

  /// Rings and tells the waiter when a table's food has just become ready in the kitchen.
  void _announceReady(List<OpenBill> next) {
    final before = {for (final b in _bills) if (b.ready) b.uuid};
    if (_data == null) return;
    final fresh = next.where((b) => b.ready && !before.contains(b.uuid)).toList();
    if (fresh.isEmpty) return;
    sounds.play('notify');
    ScaffoldMessenger.of(context)
      ..clearSnackBars()
      ..showSnackBar(SnackBar(
        content: Text(tr('food_ready', {'tables': fresh.map((b) => b.name).join('، ')})),
        backgroundColor: nuqtaSuccess,
        behavior: SnackBarBehavior.floating,
      ));
  }

  void _setView(String v) {
    widget.session.floorView = v;
    setState(() => _view = v);
    _maybeTour();
  }

  void _maybeTour({bool force = false}) {
    if (_view != '3d' || _touring || (!force && widget.session.tourSeen('floor3d'))) return;
    final data = _data;
    if (data == null || _floors(data).isEmpty) return;
    _touring = true;
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!mounted) return;
      await showTour(context, [
        TourStep('tour_stage_title', 'tour_stage_body', target: _keys.stage),
        TourStep('tour_pins_title', 'tour_pins_body'),
        TourStep('tour_legend_title', 'tour_legend_body', target: _keys.legend),
        TourStep('tour_controls_title', 'tour_controls_body', target: _keys.controls),
        TourStep('tour_sound_title', 'tour_sound_body', target: _viewKey),
      ]);
      _touring = false;
      await widget.session.markTourSeen('floor3d');
    });
  }

  Future<void> _refresh() async {
    final data = _data;
    if (data == null || data.configId == 0) return _load();
    try {
      final bills = await _api.floor(data.configId);
      if (mounted) {
        _announceReady(bills);
        setState(() {
          _bills = bills;
          _error = null;
        });
      }
    } on ApiError catch (e) {
      _handle(e);
    }
  }

  void _handle(ApiError e) {
    if (e.reason == 'unauthenticated') {
      _signOut();
      return;
    }
    if (mounted) {
      if (_error == null) sounds.play('error');
      setState(() => _error = tr(e.reason == 'no_permission' ? 'no_permission' : 'no_server'));
    }
  }

  Future<void> _signOut() async {
    _timer?.cancel();
    await widget.session.signOut();
    widget.onSignedOut();
  }

  Future<void> _open(DiningTable table) async {
    final data = _data!;
    final bills = _bills.where((b) => b.tableId == table.id).toList();
    String? uuid = bills.isEmpty ? null : bills.first.uuid;
    if (bills.length > 1) {
      uuid = await showModalBottomSheet<String>(
        context: context,
        builder: (_) => SafeArea(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            for (final b in bills)
              ListTile(title: Text(b.name), trailing: Text(formatMoney(b.total, decimals: data.decimals, currency: data.currency)), onTap: () => Navigator.pop(context, b.uuid)),
            ListTile(leading: const Icon(Icons.add), title: Text(tr('new')), onTap: () => Navigator.pop(context, '')),
          ]),
        ),
      );
      if (uuid == null) return;
      if (uuid.isEmpty) uuid = null;
    }
    if (!mounted) return;
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => TicketScreen(api: _api, data: data, table: table, uuid: uuid),
    ));
    _refresh();
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    return Scaffold(
      appBar: AppBar(
        title: Text(data == null ? tr('tables') : data.registers.firstWhere((r) => r.id == data.configId, orElse: () => (id: 0, name: tr('tables'))).name),
        actions: [
          if (data != null && data.registers.length > 1)
            PopupMenuButton<int>(
              tooltip: tr('register'),
              icon: const Icon(Icons.point_of_sale_outlined),
              onSelected: (id) => _load(id),
              itemBuilder: (_) => [for (final r in data.registers) CheckedPopupMenuItem(value: r.id, checked: r.id == data.configId, child: Text(r.name))],
            ),
          IconButton(
            key: _viewKey,
            tooltip: tr(_view == '3d' ? 'view_2d' : 'view_3d'),
            icon: Icon(_view == '3d' ? Icons.grid_view_outlined : Icons.view_in_ar_outlined),
            onPressed: () => _setView(_view == '3d' ? '2d' : '3d'),
          ),
          IconButton(tooltip: tr('refresh'), icon: const Icon(Icons.refresh), onPressed: _load),
          LanguageButton(session: widget.session),
          PopupMenuButton<String>(
            onSelected: (v) => switch (v) {
              'sound' => showSoundSheet(context),
              'tour' => _view == '3d' ? _maybeTour(force: true) : _setViewAndTour(),
              _ => _signOut(),
            },
            itemBuilder: (_) => [
              PopupMenuItem(value: 'sound', child: ListTile(leading: const Icon(Icons.volume_up_outlined), title: Text(tr('sound')))),
              PopupMenuItem(value: 'tour', child: ListTile(leading: const Icon(Icons.help_outline), title: Text(tr('help')))),
              PopupMenuItem(value: 'logout', child: ListTile(leading: const Icon(Icons.logout), title: Text(tr('logout')))),
            ],
          ),
        ],
      ),
      body: SafeArea(child: _body(context)),
    );
  }

  void _setViewAndTour() {
    _setView('3d');
    _maybeTour(force: true);
  }

  Widget _body(BuildContext context) {
    final data = _data;
    if (data == null) {
      return Center(
        child: _error == null
            ? const CircularProgressIndicator()
            : Padding(
                padding: const EdgeInsets.all(24),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  Text(_error!, textAlign: TextAlign.center),
                  const SizedBox(height: 12),
                  OutlinedButton(onPressed: _load, child: Text(tr('refresh'))),
                ]),
              ),
      );
    }
    final floors = _floors(data);
    if (floors.isEmpty) return Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(tr('no_tables'), textAlign: TextAlign.center)));
    if (_view == '3d') return _body3d(context, data, floors);
    return RefreshIndicator(
      onRefresh: _refresh,
      child: ListView(
        padding: const EdgeInsets.all(12),
        children: [
          if (_error != null)
            Card(color: Theme.of(context).colorScheme.errorContainer, child: Padding(padding: const EdgeInsets.all(12), child: Text(_error!))),
          for (final floor in floors) ...[
            Padding(padding: const EdgeInsets.fromLTRB(4, 12, 4, 8), child: Text(floor.name, style: Theme.of(context).textTheme.titleMedium)),
            GridView.count(
              crossAxisCount: MediaQuery.sizeOf(context).width > 600 ? 5 : 3,
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              mainAxisSpacing: 8,
              crossAxisSpacing: 8,
              childAspectRatio: 1.05,
              children: [for (final t in floor.tables) _tableTile(context, data, t)],
            ),
          ],
        ],
      ),
    );
  }

  Widget _tableTile(BuildContext context, WaiterData data, DiningTable table) {
    final bills = _bills.where((b) => b.tableId == table.id).toList();
    final busy = bills.isNotEmpty;
    final ready = bills.any((b) => b.ready);
    final unsent = bills.any((b) => b.unsent);
    final primary = Theme.of(context).colorScheme.primary;
    final color = ready ? nuqtaSuccess : (busy ? primary : const Color(0xFF94A3B8));
    final total = bills.fold(0, (s, b) => s + b.total);
    return Material(
      color: busy ? color.withValues(alpha: 0.08) : Colors.white,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12), side: BorderSide(color: color, width: busy ? 2 : 1)),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () => _open(table),
        child: Padding(
          padding: const EdgeInsets.all(8),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text(table.name, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w600, color: busy ? color : null)),
              const SizedBox(height: 4),
              Text(
                busy ? formatMoney(total, decimals: data.decimals, currency: data.currency) : tr('free'),
                style: Theme.of(context).textTheme.bodySmall,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
              if (ready || unsent)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(ready ? tr('ready') : tr('not_sent'),
                      style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: ready ? nuqtaSuccess : nuqtaWarning)),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _body3d(BuildContext context, WaiterData data, List<Floor> floors) {
    final floor = floors[_floorIndex.clamp(0, floors.length - 1)];
    return Column(children: [
      if (_error != null)
        Container(
          width: double.infinity,
          color: Theme.of(context).colorScheme.errorContainer,
          padding: const EdgeInsets.all(10),
          child: Text(_error!),
        ),
      if (floors.length > 1)
        SizedBox(
          height: 52,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            children: [
              for (var i = 0; i < floors.length; i++)
                Padding(
                  padding: const EdgeInsetsDirectional.only(end: 8),
                  child: ChoiceChip(
                    label: Text(_floorLabel(floors[i])),
                    selected: floors[i].id == floor.id,
                    onSelected: (_) => setState(() => _floorIndex = i),
                  ),
                ),
            ],
          ),
        ),
      Expanded(
        child: Floor3DView(
          key: ValueKey(floor.id),
          floor: floor,
          bills: _bills,
          currency: data.currency,
          decimals: data.decimals,
          keys: _keys,
          onOpen: _open,
        ),
      ),
    ]);
  }

  /// "Hall · 3 ready" so a waiter on another floor sees where the food is waiting.
  String _floorLabel(Floor f) {
    final ready = f.tables.where((t) => tableState(t.id, _bills) == TableState.ready).length;
    return ready == 0 ? f.name : '${f.name} · $ready ${tr('ready')}';
  }
}
