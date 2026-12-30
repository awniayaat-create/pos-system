import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'auth.dart';
import 'cart.dart';
import 'home.dart';
import 'state.dart';
import 'tracking.dart';

class OrdersPage extends StatefulWidget {
  const OrdersPage({super.key, required this.onShop});
  final VoidCallback onShop;
  @override
  State<OrdersPage> createState() => _OrdersPageState();
}

class _OrdersPageState extends State<OrdersPage> {
  int _tab = 0;
  ApiError? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      await context.readShop.loadOrders();
      if (mounted) setState(() => _error = null);
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final orders = shop.orders;
    if (!shop.signedIn) {
      return SafeArea(child: Blank(art: 'receipt', title: 'طلباتك تصير هنا', text: 'سجل دخولك حتى تتابع طلبك وتعيده بضغطة.', action: 'دخول', onAction: () async => await needAccount(context) ? _load() : null));
    }
    final list = [for (final o in orders ?? const <Order>[]) if (o.active == (_tab == 0)) o];
    return SafeArea(
      bottom: false,
      child: Column(children: [
        const Padding(padding: EdgeInsets.fromLTRB(20, 14, 20, 12), child: Align(alignment: AlignmentDirectional.centerStart, child: Text('طلباتي', style: TextStyle(fontSize: 26, fontWeight: FontWeight.w700)))),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 20), child: Segments(labels: const ['هسه', 'السابقة'], value: _tab, onChanged: (v) => setState(() => _tab = v))),
        Expanded(
          child: RefreshIndicator(
            color: context.c.brand,
            onRefresh: _load,
            child: orders == null && _error == null
                ? Shimmer(child: ListView(padding: const EdgeInsets.all(20), children: [for (var i = 0; i < 4; i++) const Padding(padding: EdgeInsets.only(bottom: 14), child: Bone(height: 118, radius: 22))]))
                : list.isEmpty
                    ? LayoutBuilder(
                        builder: (_, box) => ListView(children: [
                          SizedBox(
                            height: box.maxHeight,
                            child: _error != null && orders == null
                                ? Blank(art: 'receipt', title: 'ما وصلت طلباتك', text: _error!.message, action: 'حاول مرة ثانية', onAction: _load)
                                : _tab == 0
                                    ? Blank(art: 'scooter', title: 'ماكو طلب بالطريق', text: 'شنو مشتهي؟', action: 'شوف المحلات', onAction: widget.onShop)
                                    : const Blank(art: 'receipt', title: 'بعدك ما طلبت', text: 'أول طلب يوصلك تلكاه هنا.'),
                          ),
                        ]),
                      )
                    : ListView.separated(
                        key: ValueKey(_tab),
                        padding: const EdgeInsets.fromLTRB(20, 16, 20, 130),
                        itemCount: list.length,
                        separatorBuilder: (_, _) => const SizedBox(height: 14),
                        itemBuilder: (_, i) => Rise(index: i, child: _OrderCard(list[i])),
                      ),
          ),
        ),
      ]),
    );
  }
}

class _OrderCard extends StatelessWidget {
  const _OrderCard(this.o);
  final Order o;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final color = switch (o.stage) { Stage.delivered => c.success, Stage.cancelled => c.danger, _ => c.brand };
    return Pressable(
      onTap: () => go(context, TrackingPage(order: o)),
      child: Panel(
        padding: const EdgeInsets.all(14),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Row(children: [
            SizedBox.square(dimension: 56, child: Photo(url: o.storeLogo, art: o.storeArt, color: o.storeColor, artSize: 42, radius: 16)),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(o.storeName, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                Text('${day(o.placedAt)}، ${clock(o.placedAt)}', style: TextStyle(color: c.muted, fontSize: 13)),
              ]),
            ),
            Tag(o.short, color: color),
          ]),
          const SizedBox(height: 10),
          Text(o.errand ? (o.errandWhat ?? '') : o.lines.map((l) => l.quantity > 1 ? '${l.quantity} ${l.name}' : l.name).join('، '), maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.muted, height: 1.5)),
          const SizedBox(height: 10),
          Row(children: [
            Expanded(child: Text(money(o.total), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16))),
            if (!o.active && o.storeId != null) ReorderButton(o, height: 40),
            if (o.active) Text('تابع الطلب', style: TextStyle(color: c.brand, fontWeight: FontWeight.w700)),
          ]),
        ]),
      ),
    );
  }
}
