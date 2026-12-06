import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../models.dart';
import '../money.dart';
import '../session.dart';
import '../strings.dart';
import '../theme.dart';
import 'language_button.dart';
import 'ticket.dart';

/// Tables of the register's floors, coloured by their open bill. Refreshes every 15 seconds.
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
      if (mounted) {
        setState(() {
          _data = data;
          _bills = bills;
          _error = null;
        });
      }
    } on ApiError catch (e) {
      _handle(e);
    }
  }

  Future<void> _refresh() async {
    final data = _data;
    if (data == null || data.configId == 0) return _load();
    try {
      final bills = await _api.floor(data.configId);
      if (mounted) {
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
    if (mounted) setState(() => _error = tr(e.reason == 'no_permission' ? 'no_permission' : 'no_server'));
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
          IconButton(tooltip: tr('refresh'), icon: const Icon(Icons.refresh), onPressed: _load),
          LanguageButton(session: widget.session),
          IconButton(tooltip: tr('logout'), icon: const Icon(Icons.logout), onPressed: _signOut),
        ],
      ),
      body: SafeArea(child: _body(context)),
    );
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
    final floors = data.floors.where((f) => f.tables.isNotEmpty).toList();
    if (floors.isEmpty) return Center(child: Padding(padding: const EdgeInsets.all(24), child: Text(tr('no_tables'), textAlign: TextAlign.center)));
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
}
