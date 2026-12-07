import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../models.dart';
import '../money.dart';
import '../sound.dart';
import '../strings.dart';
import '../theme.dart';
import 'options_sheet.dart';

/// One table's bill: the menu to add dishes and the bill to save or send to the kitchen.
class TicketScreen extends StatefulWidget {
  const TicketScreen({super.key, required this.api, required this.data, required this.table, this.uuid});
  final Api api;
  final WaiterData data;
  final DiningTable table;

  /// The open bill, or null to start one.
  final String? uuid;

  @override
  State<TicketScreen> createState() => _TicketScreenState();
}

class _TicketScreenState extends State<TicketScreen> with SingleTickerProviderStateMixin {
  Ticket? _ticket;
  bool _busy = false;
  int? _category;
  String _search = '';
  late final TabController _tabs = TabController(length: 2, vsync: this);

  WaiterData get _data => widget.data;
  String _money(int v) => formatMoney(v, decimals: _data.decimals, currency: _data.currency);

  @override
  void initState() {
    super.initState();
    if (widget.uuid == null) {
      _ticket = Ticket(uuid: newUuid(), configId: _data.configId, tableId: widget.table.id, name: widget.table.name);
      _tabs.index = 1;
    } else {
      _reload();
    }
  }

  Future<void> _reload() async {
    try {
      final t = await widget.api.ticket(widget.uuid ?? _ticket!.uuid);
      if (mounted) setState(() => _ticket = t);
    } on ApiError catch (e) {
      _toast(tr(e.reason == 'no_permission' ? 'no_permission' : 'no_server'));
    }
  }

  void _toast(String text, {bool good = false}) {
    ScaffoldMessenger.of(context)
      ..clearSnackBars()
      ..showSnackBar(SnackBar(content: Text(text), backgroundColor: good ? nuqtaSuccess : null, behavior: SnackBarBehavior.floating));
  }

  Future<void> _add(Product p) async {
    if (!p.available) {
      sounds.play('warning');
      return _toast(tr('sold_out'));
    }
    final groups = _data.groupsFor(p.id);
    var options = <Option>[];
    if (groups.isNotEmpty) {
      final picked = await showOptionsSheet(context, p, groups, _money);
      if (picked == null) return;
      options = picked;
    }
    sounds.play('add');
    setState(() => _ticket!.add(p, options));
  }

  void _setQty(TicketLine line, double q) {
    final before = line.quantity;
    if (!_ticket!.setQuantity(line, q)) {
      sounds.play('warning');
      return _toast(tr('ask_manager'));
    }
    sounds.play(q < before ? 'remove' : 'add');
    setState(() {});
  }

  Future<void> _note(TicketLine line) async {
    if (line.sent > 0) {
      sounds.play('warning');
      return _toast(tr('ask_manager'));
    }
    final ctl = TextEditingController(text: line.note);
    final note = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(line.name),
        content: TextField(controller: ctl, autofocus: true, maxLength: 255, decoration: InputDecoration(labelText: tr('note'), hintText: tr('note_hint'))),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(tr('cancel'))),
          FilledButton(onPressed: () => Navigator.pop(ctx, ctl.text.trim()), child: Text(tr('done'))),
        ],
      ),
    );
    if (note != null) setState(() => line.note = note);
  }

  Future<void> _save(bool send) async {
    final t = _ticket!;
    setState(() => _busy = true);
    try {
      final saved = await widget.api.save(t, send: send);
      setState(() => _ticket = saved);
      sounds.play(send ? 'paid' : 'success');
      _toast(tr(send ? 'sent_ok' : 'saved'), good: true);
    } on ApiError catch (e) {
      if (e.body?['ticket'] is Map<String, dynamic>) setState(() => _ticket = Ticket.fromJson(e.body!['ticket']));
      sounds.play(e.reason == 'conflict' ? 'warning' : 'error');
      final key = switch (e.reason) { 'conflict' => 'conflict', 'closed' => 'closed', 'void_not_allowed' => 'ask_manager', 'no_permission' => 'no_permission', _ => 'no_server' };
      _toast(e.message ?? tr(key));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<bool> _confirmLeave() async {
    if (!(_ticket?.dirty ?? false)) return true;
    final leave = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        content: Text(tr('unsaved')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, true), child: Text(tr('leave'))),
          FilledButton(onPressed: () => Navigator.pop(ctx, false), child: Text(tr('stay'))),
        ],
      ),
    );
    return leave ?? false;
  }

  @override
  Widget build(BuildContext context) {
    final t = _ticket;
    return PopScope(
      canPop: !(t?.dirty ?? false),
      onPopInvokedWithResult: (didPop, _) async {
        if (!didPop && await _confirmLeave() && context.mounted) Navigator.of(context).pop();
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(widget.table.name),
          bottom: TabBar(controller: _tabs, tabs: [
            Tab(text: t == null || t.lines.isEmpty ? tr('bill') : '${tr('bill')} (${formatQty(t.lines.fold(0.0, (n, l) => n + l.quantity))})'),
            Tab(text: tr('menu')),
          ]),
          actions: [IconButton(tooltip: tr('refresh'), icon: const Icon(Icons.refresh), onPressed: widget.uuid == null && t?.version == null ? null : _reload)],
        ),
        body: t == null ? const Center(child: CircularProgressIndicator()) : TabBarView(controller: _tabs, children: [_bill(t), _menu()]),
        bottomNavigationBar: t == null ? null : _actions(t),
      ),
    );
  }

  Widget _actions(Ticket t) {
    final unsent = t.unsentCount;
    final total = t.dirty || t.version == null ? t.estimate : t.total;
    return SafeArea(
      child: Container(
        decoration: const BoxDecoration(color: Colors.white, border: Border(top: BorderSide(color: Color(0xFFE2E8F0)))),
        padding: const EdgeInsets.fromLTRB(12, 10, 12, 12),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Row(children: [
            Text(tr('total'), style: Theme.of(context).textTheme.titleMedium),
            const Spacer(),
            Text(_money(total), style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
          ]),
          const SizedBox(height: 10),
          Row(children: [
            OutlinedButton.icon(onPressed: !t.dirty || _busy ? null : () => _save(false), icon: const Icon(Icons.save_outlined), label: Text(tr('save'))),
            const SizedBox(width: 8),
            Expanded(
              child: FilledButton.icon(
                onPressed: (unsent == 0 && !t.dirty) || _busy ? null : () => _save(true),
                icon: _busy ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2)) : const Icon(Icons.send),
                label: Text(unsent > 0 ? '${tr('send')} (${formatQty(unsent)})' : tr('send')),
              ),
            ),
          ]),
        ]),
      ),
    );
  }

  Widget _bill(Ticket t) {
    return ListView(
      padding: const EdgeInsets.all(12),
      children: [
        Card(
          child: ListTile(
            leading: const Icon(Icons.people_outline),
            title: Text(tr('guests')),
            trailing: _stepper(t.guests.toDouble(), (v) => setState(() => t.guests = v.toInt().clamp(0, 500))),
          ),
        ),
        const SizedBox(height: 8),
        if (t.lines.isEmpty)
          Padding(padding: const EdgeInsets.all(32), child: Text(tr('empty_bill'), textAlign: TextAlign.center, style: const TextStyle(color: Colors.black54))),
        for (final l in t.lines)
          Card(
            child: InkWell(
              borderRadius: BorderRadius.circular(12),
              onTap: () => _note(l),
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 10, 8, 10),
                child: Row(children: [
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(l.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                      if (l.options.isNotEmpty) Text(l.options.map((o) => o.name).join('، '), style: const TextStyle(color: Colors.black54, fontSize: 13)),
                      if (l.note.isNotEmpty) Text('✎ ${l.note}', style: const TextStyle(color: nuqtaWarning, fontSize: 13)),
                      const SizedBox(height: 2),
                      Text.rich(TextSpan(style: const TextStyle(fontSize: 13), children: [
                        TextSpan(text: _money(l.amount), style: const TextStyle(color: Colors.black54)),
                        if (l.sent > 0) TextSpan(text: ' · ${tr('sent')} ${formatQty(l.sent)}', style: const TextStyle(color: nuqtaSuccess)),
                        if (l.unsent > 0) TextSpan(text: ' · ${tr('new')} ${formatQty(l.unsent)}', style: const TextStyle(color: nuqtaWarning)),
                      ])),
                    ]),
                  ),
                  _stepper(l.quantity, (v) => _setQty(l, v)),
                ]),
              ),
            ),
          ),
      ],
    );
  }

  Widget _stepper(double value, void Function(double) onChanged) {
    return Row(mainAxisSize: MainAxisSize.min, children: [
      IconButton.outlined(onPressed: value > 0 ? () => onChanged(value - 1) : null, icon: const Icon(Icons.remove), visualDensity: VisualDensity.compact),
      SizedBox(width: 36, child: Text(formatQty(value), textAlign: TextAlign.center, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600))),
      IconButton.outlined(onPressed: () => onChanged(value + 1), icon: const Icon(Icons.add), visualDensity: VisualDensity.compact),
    ]);
  }

  Widget _menu() {
    final usedCategories = _data.products.map((p) => p.categoryId).toSet();
    final categories = _data.categories.where((c) => usedCategories.contains(c.id)).toList();
    final q = _search.trim().toLowerCase();
    final products = _data.products
        .where((p) => (_category == null || p.categoryId == _category) && (q.isEmpty || p.name.toLowerCase().contains(q)))
        .toList();
    final counts = <int, double>{};
    for (final l in _ticket?.lines ?? <TicketLine>[]) {
      counts[l.productId] = (counts[l.productId] ?? 0) + l.quantity;
    }
    return Column(children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(12, 12, 12, 4),
        child: TextField(
          onChanged: (v) => setState(() => _search = v),
          decoration: InputDecoration(hintText: tr('search'), prefixIcon: const Icon(Icons.search), isDense: true),
        ),
      ),
      SizedBox(
        height: 48,
        child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6), children: [
          ChoiceChip(label: Text(tr('all')), selected: _category == null, onSelected: (_) => setState(() => _category = null)),
          for (final c in categories)
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 6),
              child: ChoiceChip(label: Text(c.name), selected: _category == c.id, onSelected: (_) => setState(() => _category = c.id)),
            ),
        ]),
      ),
      Expanded(
        child: GridView.builder(
          padding: const EdgeInsets.all(12),
          gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(maxCrossAxisExtent: 180, mainAxisSpacing: 8, crossAxisSpacing: 8, childAspectRatio: 1.25),
          itemCount: products.length,
          itemBuilder: (context, i) {
            final p = products[i];
            final n = counts[p.id] ?? 0;
            return Material(
              color: p.available ? Colors.white : const Color(0xFFF1F5F9),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(12),
                side: BorderSide(color: n > 0 ? Theme.of(context).colorScheme.primary : const Color(0xFFE2E8F0), width: n > 0 ? 2 : 1),
              ),
              child: InkWell(
                borderRadius: BorderRadius.circular(12),
                onTap: () => _add(p),
                child: Padding(
                  padding: const EdgeInsets.all(10),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Expanded(child: Text(p.name, maxLines: 3, overflow: TextOverflow.ellipsis, style: TextStyle(fontWeight: FontWeight.w600, color: p.available ? null : Colors.black38))),
                    Row(children: [
                      Expanded(child: Text(p.available ? _money(p.price) : tr('sold_out'), style: const TextStyle(fontSize: 13, color: Colors.black54))),
                      if (n > 0)
                        CircleAvatar(radius: 12, backgroundColor: Theme.of(context).colorScheme.primary, child: Text(formatQty(n), style: const TextStyle(color: Colors.white, fontSize: 12))),
                    ]),
                  ]),
                ),
              ),
            );
          },
        ),
      ),
    ]);
  }
}
