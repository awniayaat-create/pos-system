import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'addresses.dart';
import 'cart.dart';
import 'home.dart';
import 'services.dart';
import 'state.dart';

/// Saturday first, as the week goes here. The numbers are the server's (0 = Sunday).
const _week = [6, 0, 1, 2, 3, 4, 5];

String daysText(List days) => days.length == 7 ? 'كل يوم' : 'كل ${[for (final d in _week) if (days.contains(d)) weekdays[d]].join(' و')}';

/// Makes an order come again every week.
class RepeatPage extends StatefulWidget {
  const RepeatPage(this.order, {super.key});
  final Order order;
  @override
  State<RepeatPage> createState() => _RepeatPageState();
}

class _RepeatPageState extends State<RepeatPage> {
  late final _days = <int>{widget.order.placedAt.toLocal().weekday % 7};
  String _time = '13:00';
  Json? _quote;
  ApiError? _error;
  bool _busy = false;
  int? _address;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final id = context.shop.address?.id;
    if (_quote == null && _error == null || id != _address) {
      _address = id;
      _price();
    }
  }

  Future<void> _price() async {
    try {
      final d = await context.readShop.repeatQuote(widget.order.uuid, _address);
      if (mounted) setState(() { _quote = d; _error = null; });
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Store? get _store => context.readShop.stores.where((s) => s.id == widget.order.storeId).firstOrNull;

  /// Half hours the store is open on every day picked.
  List<String> get _times {
    final today = DateTime.now();
    return [
      for (var i = 0; i < 48; i++)
        if (_days.every((d) => _store?.opens(DateTime(today.year, today.month, today.day + (d - today.weekday % 7) % 7, i ~/ 2, i.isOdd ? 30 : 0)) ?? true)) '${two(i ~/ 2)}:${i.isOdd ? '30' : '00'}',
    ];
  }

  Future<void> _pickTime() async {
    final times = _times;
    final picked = await sheet<String>(
      context,
      (context) => ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(20, 8, 20, 24), children: [
        const Text('شوكت يوصلك؟', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
        const SizedBox(height: 14),
        if (times.isEmpty) const Notice('المحل مغلق بوحد من الأيام اللي اخترتها.'),
        Wrap(spacing: 8, runSpacing: 8, children: [
          for (final t in times)
            Pressable(
              onTap: () => Navigator.pop(context, t),
              child: Container(
                width: 96,
                padding: const EdgeInsets.symmetric(vertical: 11),
                alignment: Alignment.center,
                decoration: BoxDecoration(color: t == _time ? context.c.brandSoft : context.c.surface, borderRadius: BorderRadius.circular(14), border: Border.all(color: t == _time ? context.c.brand : context.c.line)),
                child: Text(clockOf(t), style: const TextStyle(fontWeight: FontWeight.w600)),
              ),
            ),
        ]),
      ]),
      tall: true,
    );
    if (picked != null) setState(() => _time = picked);
  }

  Future<void> _save() async {
    setState(() => _busy = true);
    try {
      await context.readShop.addRepeat(widget.order.uuid, {'address_id': widget.order.pickup ? null : _address, 'days': _days.toList(), 'time': _time, 'total': (_quote!['quote'] as Json)['total']});
      if (!mounted) return;
      toast(context, 'صار. نطلبه إلك ${daysText(_days.toList())}.');
      Navigator.pushReplacement(context, MaterialPageRoute<void>(builder: (_) => const RepeatsPage()));
    } on ApiError catch (e) {
      if (!mounted) return;
      toast(context, e.message, bad: true);
      if (e.reason == 'price_changed') await _price();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final o = widget.order;
    final shop = context.shop;
    final quote = _quote?['quote'] as Json?;
    final address = shop.addresses.isEmpty ? null : shop.address;
    return Scaffold(
      appBar: AppBar(title: const Text('كرره كل أسبوع')),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 24), children: [
        Panel(
          child: Row(children: [
            SizedBox.square(dimension: 52, child: Photo(url: o.storeLogo, art: o.storeArt, color: o.storeColor, artSize: 38, radius: 15)),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(o.storeName, style: const TextStyle(fontWeight: FontWeight.w700)),
                Text(o.lines.map((l) => l.quantity > 1 ? '${l.quantity} ${l.name}' : l.name).join('، '), maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.muted, height: 1.5, fontSize: 13.5)),
              ]),
            ),
          ]),
        ),
        const Heading('يا أيام؟', padding: EdgeInsets.fromLTRB(0, 22, 0, 12)),
        Wrap(spacing: 8, runSpacing: 8, children: [
          for (final d in _week)
            Semantics(
              selected: _days.contains(d),
              child: Pressable(
                haptic: true,
                onTap: () => setState(() => _days.contains(d) && _days.length > 1 ? _days.remove(d) : _days.add(d)),
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 180),
                  padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 11),
                  decoration: BoxDecoration(color: _days.contains(d) ? c.brand : c.surface, borderRadius: BorderRadius.circular(15), border: Border.all(color: _days.contains(d) ? c.brand : c.line)),
                  child: Text(weekdays[d], style: TextStyle(fontWeight: FontWeight.w600, color: _days.contains(d) ? Colors.white : c.ink)),
                ),
              ),
            ),
        ]),
        const SizedBox(height: 18),
        Pressable(
          onTap: _pickTime,
          child: Panel(
            padding: const EdgeInsets.all(13),
            child: Row(children: [const Art('clock', size: 40), const SizedBox(width: 12), Expanded(child: Text(clockOf(_time), style: const TextStyle(fontWeight: FontWeight.w700))), Text('تغيير', style: TextStyle(color: c.brand, fontWeight: FontWeight.w600))]),
          ),
        ),
        if (!o.pickup) ...[
          const SizedBox(height: 12),
          if (address != null) AddressTile(address, onTap: () => pickAddress(context), trailing: Text('تغيير', style: TextStyle(color: c.brand, fontWeight: FontWeight.w600))) else QuietButton('ضيف عنوان التوصيل', icon: Icons.add_location_alt_outlined, color: c.brand, onTap: () => go<void>(context, const AddressPage())),
        ],
        const SizedBox(height: 18),
        Notice('نبعث الطلب للمحل قبل ساعة من وقته ونخبرك. إذا زاد السعر ما نطلب إلا بعد موافقتك، وتكدر توقفه أي وقت.', icon: Icons.info_outline_rounded, color: c.brand),
      ]),
      bottomNavigationBar: BottomBox(
        problem: _error?.message,
        child: MainButton('كرره ${daysText(_days.toList())}', busy: _busy, trailing: quote == null ? null : money(quote['total'] as int), onTap: quote == null || _error != null ? null : _save),
      ),
    );
  }
}

/// All weekly orders: pause, go on, agree to a new price, or delete.
class RepeatsPage extends StatefulWidget {
  const RepeatsPage({super.key});
  @override
  State<RepeatsPage> createState() => _RepeatsPageState();
}

class _RepeatsPageState extends State<RepeatsPage> {
  List<Json>? _list;
  ApiError? _error;

  @override
  void initState() {
    super.initState();
    _run(() => context.readShop.repeats());
  }

  Future<void> _run(Future<List<Json>> Function() work) async {
    try {
      final list = await work();
      if (mounted) setState(() { _list = list; _error = null; });
    } on ApiError catch (e) {
      if (!mounted) return;
      _list == null ? setState(() => _error = e) : toast(context, e.message, bad: true);
    }
  }

  /// Agreeing to the total last seen tells the new one, if it moved; the customer says yes to that.
  Future<void> _agree(Json r) => _run(() async {
        final shop = context.readShop;
        final id = r['id'] as int;
        try {
          return await shop.changeRepeat(id, {'total': r['total']});
        } on ApiError catch (e) {
          final total = (e.body['quote'] as Json?)?['total'] as int?;
          if (total == null || !mounted) rethrow;
          if (!await confirm(context, 'صار السعر ${money(total)}', text: 'كان ${money(r['total'] as int)}. نكمل نطلبه إلك كل أسبوع؟', yes: 'موافق', no: 'مو هسه')) return _list!;
          return shop.changeRepeat(id, {'total': total});
        }
      });

  @override
  Widget build(BuildContext context) {
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: const Text('طلباتي الأسبوعية')),
      body: Loaded(
        data: list == null ? null : const {},
        error: _error,
        retry: () => _run(() => context.readShop.repeats()),
        builder: (_) => list!.isEmpty
            ? const Blank(art: 'repeat', title: 'ماكو طلب أسبوعي', text: 'افتح أي طلب من "طلباتي" واضغط "كرره كل أسبوع"، ونطلبه إلك بالأيام اللي تختارها.')
            : ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 32), children: [for (final (i, r) in list.indexed) Rise(key: ValueKey(r['id']), index: i, child: Padding(padding: const EdgeInsets.only(bottom: 14), child: _card(r)))]),
      ),
    );
  }

  Widget _card(Json r) {
    final c = context.c;
    final shop = context.readShop;
    final store = r['store'] as Json?;
    final on = r['is_active'] == true;
    final next = r['next_at'] == null ? null : DateTime.parse('${r['next_at']}');
    return Panel(
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Opacity(opacity: on ? 1 : .5, child: SizedBox.square(dimension: 52, child: Photo(url: store?['logo'] as String?, art: '${store?['art'] ?? 'store'}', color: hex(store?['color'] as String?, c.brand), artSize: 38, radius: 15))),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${store?['name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
              Text('${daysText(r['days'] as List)}، ${clockOf('${r['time']}')}', style: TextStyle(color: c.brand, fontWeight: FontWeight.w600, fontSize: 13.5)),
            ]),
          ),
          Switch(value: on, onChanged: (v) => _run(() => shop.changeRepeat(r['id'] as int, {'is_active': v}))),
        ]),
        const SizedBox(height: 10),
        Text('${r['summary']}', style: TextStyle(color: c.muted, height: 1.5)),
        if (r['address'] != null) Padding(padding: const EdgeInsets.only(top: 4), child: Fact(Icons.location_on_outlined, '${r['address']}')),
        if (r['problem'] != null) ...[
          const SizedBox(height: 10),
          Notice('${r['problem']}', icon: Icons.error_outline_rounded),
          const SizedBox(height: 8),
          QuietButton('وافق وكمل', height: 44, icon: Icons.check_rounded, color: c.brand, onTap: () => _agree(r)),
        ],
        const Padding(padding: EdgeInsets.symmetric(vertical: 10), child: Divider()),
        Row(children: [
          Expanded(child: Text(next == null ? 'موقف' : 'الجاي: ${day(next)}، ${clock(next)}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5))),
          Text(money(r['total'] as int), style: const TextStyle(fontWeight: FontWeight.w700)),
          IconButton(
            tooltip: 'احذف الطلب الأسبوعي',
            icon: Icon(Icons.delete_outline_rounded, color: c.muted),
            onPressed: () async {
              if (await confirm(context, 'تحذف الطلب الأسبوعي؟', yes: 'احذف', bad: true)) await _run(() => shop.deleteRepeat(r['id'] as int));
            },
          ),
        ]),
      ]),
    );
  }
}
