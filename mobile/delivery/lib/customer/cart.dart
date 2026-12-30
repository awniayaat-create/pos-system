import 'dart:async';

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'addresses.dart';
import 'auth.dart';
import 'home.dart';
import 'state.dart';
import 'store_page.dart';
import 'tracking.dart';

/// The bar that rises once the cart has something, and bounces at every new item.
class CartBar extends StatefulWidget {
  const CartBar({super.key, this.visible = true, this.bottom});
  final bool visible;
  final double? bottom;
  @override
  State<CartBar> createState() => _CartBarState();
}

class _CartBarState extends State<CartBar> with SingleTickerProviderStateMixin {
  late final _bump = AnimationController(vsync: this, duration: const Duration(milliseconds: 380));
  int _pieces = 0;

  @override
  void dispose() {
    _bump.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final c = context.c;
    final show = widget.visible && shop.pieces > 0;
    if (shop.pieces > _pieces && _pieces > 0 && !context.still) {
      // Lands together with the dish that flies in.
      Future.delayed(const Duration(milliseconds: 440), () => mounted ? _bump.forward(from: 0) : null);
    }
    _pieces = shop.pieces;
    final over = shop.cartStore?.freeOver;
    return AnimatedSlide(
      offset: Offset(0, show ? 0 : 1.6),
      duration: const Duration(milliseconds: 420),
      curve: show ? Curves.easeOutBack : Curves.easeIn,
      child: IgnorePointer(
        ignoring: !show,
        child: Padding(
          padding: EdgeInsets.fromLTRB(16, 0, 16, widget.bottom ?? 14 + MediaQuery.paddingOf(context).bottom),
          child: ScaleTransition(
            scale: TweenSequence([TweenSequenceItem(tween: Tween(begin: 1.0, end: 1.045), weight: 1), TweenSequenceItem(tween: Tween(begin: 1.045, end: 1.0), weight: 2)]).animate(CurvedAnimation(parent: _bump, curve: Curves.easeOut)),
            child: Pressable(
              label: 'السلة، ${itemsCount(shop.pieces)}، ${money(shop.subtotal)}',
              haptic: true,
              onTap: () => go(context, CartPage(fromStore: widget.bottom == null)),
              child: Container(
                clipBehavior: Clip.antiAlias,
                decoration: BoxDecoration(color: c.brand, borderRadius: BorderRadius.circular(22), boxShadow: [BoxShadow(color: c.brandDeep.withValues(alpha: .35), blurRadius: 22, offset: const Offset(0, 8))]),
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  SizedBox(
                    height: 60,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      child: DefaultTextStyle.merge(
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700),
                        child: Row(children: [
                          Container(width: 34, height: 34, alignment: Alignment.center, decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(12)), child: Rolling('${shop.pieces}', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700))),
                          const SizedBox(width: 12),
                          Expanded(child: Text(widget.bottom != null ? 'سلة ${shop.cartStore?.name ?? ''}' : 'شوف السلة', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 16))),
                          Money(shop.subtotal, color: Colors.white, size: 16),
                        ]),
                      ),
                    ),
                  ),
                  if (over != null) TweenAnimationBuilder(tween: Tween(end: (shop.subtotal / over).clamp(0.0, 1.0)), duration: const Duration(milliseconds: 500), curve: Curves.easeOutCubic, builder: (_, v, _) => LinearProgressIndicator(value: v, minHeight: 4, color: c.gold, backgroundColor: Colors.white12)),
                ]),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// Keeps a price from the server for the cart as it is now.
mixin _Quoting<T extends StatefulWidget> on State<T> {
  Quote? quote;
  ApiError? quoteError;
  bool quoting = false;
  Timer? _wait;
  int _ask = 0;
  Object? _last;
  bool get pickup => false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    askAgain();
  }

  void askAgain({bool now = false}) {
    final shop = context.shop;
    final state = Object.hashAll([pickup, shop.code, shop.address?.id, shop.address?.at, for (final l in shop.lines) Object.hash(l, l.quantity)]);
    if ((state == _last && !now) || shop.lines.isEmpty) return;
    _last = state;
    _wait?.cancel();
    quoting = true;
    _wait = Timer(Duration(milliseconds: quote == null || now ? 0 : 280), () async {
      final ask = ++_ask;
      Quote? q;
      ApiError? error;
      try {
        q = await context.readShop.quote(pickup: pickup);
      } on ApiError catch (e) {
        error = e;
      }
      if (!mounted || ask != _ask) return;
      setState(() {
        quoting = false;
        quoteError = error;
        if (q != null) quote = q;
      });
    });
  }

  @override
  void dispose() {
    _wait?.cancel();
    super.dispose();
  }
}

class CartPage extends StatefulWidget {
  const CartPage({super.key, this.fromStore = false});

  /// Opened from the store's page: adding more goes back to it.
  final bool fromStore;
  @override
  State<CartPage> createState() => _CartPageState();
}

class _CartPageState extends State<CartPage> with _Quoting {
  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final c = context.c;
    final store = shop.cartStore;
    if (store == null) {
      return Scaffold(appBar: AppBar(title: const Text('السلة')), body: Blank(art: 'bags', title: 'سلتك فارغة', text: 'ضيف شي تشتهيه ويصير هنا.', action: 'شوف المحلات', onAction: () => Navigator.pop(context)));
    }
    final q = quote;
    final problem = quoteError?.message ?? q?.problem;
    return Scaffold(
      appBar: AppBar(
        title: Text(store.name),
        actions: [
          IconButton(
            tooltip: 'فرغ السلة',
            icon: const Icon(Icons.delete_sweep_outlined),
            onPressed: () async {
              if (await confirm(context, 'تفرغ السلة؟', yes: 'فرغها', bad: true)) shop.clearCart();
            },
          ),
        ],
      ),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 4, 20, 24), children: [
        if (store.freeOver != null) FreeDelivery(over: store.freeOver!, subtotal: shop.subtotal),
        Panel(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
          child: AnimatedSize(
            duration: const Duration(milliseconds: 260),
            curve: Curves.easeOutCubic,
            alignment: Alignment.topCenter,
            child: Column(children: [
              for (final (i, l) in shop.lines.indexed) ...[
                if (i > 0) const Divider(),
                _Line(l, key: ObjectKey(l)),
              ],
            ]),
          ),
        ),
        const SizedBox(height: 12),
        QuietButton('ضيف أصناف ثانية', icon: Icons.add_rounded, color: c.brand, onTap: () {
          widget.fromStore ? Navigator.pop(context) : go(context, StorePage(store: store, from: 'cart'));
        }),
        const SizedBox(height: 12),
        _CodeBox(quote: q),
        const SizedBox(height: 18),
        Totals(quote: q, subtotal: shop.subtotal, busy: quoting),
      ]),
      bottomNavigationBar: BottomBox(
        problem: problem,
        child: MainButton(
          'كمل الطلب',
          trailing: money(q == null || quoting ? shop.subtotal : q.total),
          busy: quoting && q == null,
          // An address outside the area is chosen on the next page, so that one does not stop here.
          onTap: quoteError != null || (q?.problem != null && q!.problemReason != 'too_far')
              ? null
              : () async {
                  if (await needAccount(context) && context.mounted) go(context, const CheckoutPage());
                },
        ),
      ),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line(this.line, {super.key});
  final CartLine line;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Dismissible(
      key: ObjectKey(line),
      direction: DismissDirection.endToStart,
      background: Container(alignment: AlignmentDirectional.centerEnd, padding: const EdgeInsets.all(18), child: Icon(Icons.delete_outline_rounded, color: c.danger)),
      onDismissed: (_) => context.readShop.setQuantity(line, 0),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 12),
        child: Row(children: [
          SizedBox.square(dimension: 62, child: Photo(url: line.image, art: line.art, artSize: 46, radius: 16)),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(line.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700)),
              if (line.choices.isNotEmpty) Text(line.choices, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.muted, fontSize: 12.5)),
              if (line.note.isNotEmpty) Text(line.note, maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.goldInk, fontSize: 12.5, fontWeight: FontWeight.w600)),
              Money(line.total, color: c.brand, size: 14.5),
            ]),
          ),
          const SizedBox(width: 8),
          QuantityStepper(value: line.quantity, binAtOne: true, size: 36, onChanged: (v) => context.readShop.setQuantity(line, v)),
        ]),
      ),
    );
  }
}

/// How far the cart is from free delivery: the scooter rides along the bar.
class FreeDelivery extends StatelessWidget {
  const FreeDelivery({super.key, required this.over, required this.subtotal});
  final int over, subtotal;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final free = subtotal >= over;
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: Panel(
        color: free ? c.success.withValues(alpha: .12) : c.brandSoft,
        border: false,
        padding: const EdgeInsets.fromLTRB(16, 13, 16, 15),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(free ? 'التوصيل صار مجاني' : 'ضيف بعد ${money(over - subtotal)} والتوصيل مجاني', style: TextStyle(fontWeight: FontWeight.w700, color: free ? c.success : c.ink)),
          const SizedBox(height: 6),
          TweenAnimationBuilder(
            tween: Tween(begin: 0.0, end: (subtotal / over).clamp(0.0, 1.0)),
            duration: const Duration(milliseconds: 700),
            curve: Curves.easeOutCubic,
            builder: (_, v, _) => LayoutBuilder(
              builder: (_, box) => SizedBox(
                height: 32,
                child: Stack(clipBehavior: Clip.none, children: [
                  Positioned(left: 0, right: 0, bottom: 3, child: Container(height: 7, decoration: BoxDecoration(color: c.surface, borderRadius: BorderRadius.circular(7)))),
                  PositionedDirectional(start: 0, bottom: 3, child: Container(height: 7, width: box.maxWidth * v, decoration: BoxDecoration(color: free ? c.success : c.brand, borderRadius: BorderRadius.circular(7)))),
                  PositionedDirectional(start: (box.maxWidth - 32) * v, bottom: 6, child: const Art('scooter', size: 30)),
                ]),
              ),
            ),
          ),
        ]),
      ),
    );
  }
}

class _CodeBox extends StatefulWidget {
  const _CodeBox({this.quote});
  final Quote? quote;
  @override
  State<_CodeBox> createState() => _CodeBoxState();
}

class _CodeBoxState extends State<_CodeBox> {
  late final _text = TextEditingController(text: context.readShop.code);
  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final c = context.c;
    final title = widget.quote?.couponTitle;
    if (title != null && shop.code.isNotEmpty) {
      return Panel(
        color: c.success.withValues(alpha: .12),
        border: false,
        padding: const EdgeInsetsDirectional.fromSTEB(14, 8, 6, 8),
        child: Row(children: [
          const Art('ticket', size: 34),
          const SizedBox(width: 10),
          Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(shop.code.toUpperCase(), style: const TextStyle(fontWeight: FontWeight.w700)), Text(title, style: TextStyle(color: c.success, fontSize: 13))])),
          IconButton(tooltip: 'شيل الكود', icon: const Icon(Icons.close_rounded), onPressed: () {
            _text.clear();
            shop.setCode('');
          }),
        ]),
      );
    }
    final field = TextField(
      controller: _text,
      textInputAction: TextInputAction.done,
      onSubmitted: (v) => shop.setCode(v.trim()),
      decoration: InputDecoration(
        hintText: 'عندك كود خصم؟',
        prefixIcon: const Padding(padding: EdgeInsets.all(10), child: Art('ticket', size: 26)),
        errorText: shop.code.isEmpty ? null : widget.quote?.couponError,
        suffixIcon: TextButton(
          onPressed: () {
            FocusScope.of(context).unfocus();
            shop.setCode(_text.text.trim());
          },
          child: const Text('طبق'),
        ),
      ),
    );
    if (shop.codes.isEmpty) return field;
    // Codes won or bought with points: one tap instead of typing.
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      field,
      const SizedBox(height: 10),
      Wrap(spacing: 8, runSpacing: 8, children: [
        for (final own in shop.codes)
          Pressable(
            haptic: true,
            onTap: () {
              FocusScope.of(context).unfocus();
              _text.text = '${own['code']}';
              shop.setCode('${own['code']}');
            },
            child: Tag('طبق ${own['title']}', icon: Icons.redeem_rounded, color: c.success),
          ),
      ]),
    ]);
  }
}

class Totals extends StatelessWidget {
  const Totals({super.key, required this.quote, required this.subtotal, required this.busy, this.pickup = false});
  final Quote? quote;
  final int subtotal;
  final bool busy, pickup;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final q = quote;
    return AnimatedOpacity(
      opacity: busy ? .45 : 1,
      duration: const Duration(milliseconds: 180),
      child: Column(children: [
        _row('الأصناف', Money(subtotal)),
        if (!pickup)
          _row(
            'التوصيل',
            q == null
                ? const Shimmer(child: Bone(width: 70, height: 16))
                : Row(children: [
                    if (q.fee < q.fullFee) Padding(padding: const EdgeInsetsDirectional.only(end: 8), child: Text(money(q.fullFee), style: TextStyle(color: c.muted, fontSize: 13, decoration: TextDecoration.lineThrough))),
                    Money(q.fee, free: true),
                  ]),
          ),
        const Padding(padding: EdgeInsets.symmetric(vertical: 8), child: Divider()),
        _row('المجموع', Money(q == null ? subtotal : subtotal + q.fee, size: 19), strong: true),
      ]),
    );
  }

  Widget _row(String label, Widget value, {bool strong = false}) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [Text(label, style: TextStyle(fontSize: strong ? 17 : 15, fontWeight: strong ? FontWeight.w700 : FontWeight.w400)), value]),
      );
}

/// The page's action, with what stands in its way above it.
class BottomBox extends StatelessWidget {
  const BottomBox({super.key, required this.child, this.problem});
  final Widget child;
  final String? problem;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Container(
      padding: EdgeInsets.fromLTRB(20, 12, 20, 14 + MediaQuery.paddingOf(context).bottom),
      decoration: BoxDecoration(color: c.surface, border: Border(top: BorderSide(color: c.line))),
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        AnimatedSize(
          duration: const Duration(milliseconds: 220),
          child: problem == null
              ? const SizedBox(width: double.infinity)
              : Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Row(children: [Icon(Icons.info_outline_rounded, size: 19, color: c.danger), const SizedBox(width: 7), Expanded(child: Text(problem!, style: TextStyle(color: c.danger, fontWeight: FontWeight.w600, fontSize: 13.5)))]),
                ),
        ),
        child,
      ]),
    );
  }
}

class CheckoutPage extends StatefulWidget {
  const CheckoutPage({super.key});
  @override
  State<CheckoutPage> createState() => _CheckoutPageState();
}

class _CheckoutPageState extends State<CheckoutPage> with _Quoting {
  bool _pickup = false, _sending = false;
  DateTime? _due;
  final _note = TextEditingController();
  @override
  bool get pickup => _pickup;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  /// Half hours from an hour ahead, today and tomorrow, within the store's hours.
  List<DateTime> _slots(Store store) {
    final now = DateTime.now();
    var t = DateTime(now.year, now.month, now.day, now.hour, now.minute < 30 ? 30 : 60).add(const Duration(minutes: 30));
    final end = DateTime(now.year, now.month, now.day + 2);
    final out = <DateTime>[];
    for (; t.isBefore(end); t = t.add(const Duration(minutes: 30))) {
      if (_opens(store, t)) out.add(t);
    }
    return out;
  }

  static bool _opens(Store s, DateTime t) {
    if (s.hours == null) return true;
    final time = '${two(t.hour)}:${two(t.minute)}';
    final today = s.hours![t.weekday % 7] as List?, before = s.hours![(t.weekday + 6) % 7] as List?;
    if (today != null) {
      final a = '${today[0]}', z = '${today[1]}';
      if (time.compareTo(a) >= 0 && (a.compareTo(z) > 0 || time.compareTo(z) < 0)) return true;
    }
    return before != null && '${before[0]}'.compareTo('${before[1]}') > 0 && time.compareTo('${before[1]}') < 0;
  }

  Future<void> _pickTime() async {
    final slots = _slots(context.readShop.cartStore!);
    final picked = await sheet<(DateTime?,)>(
      context,
      (context) => ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 24), children: [
        const Text('شوكت تريده؟', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
        const SizedBox(height: 14),
        MainButton('بأسرع وقت', icon: Icons.bolt_rounded, onTap: () => Navigator.pop(context, (null,))),
        for (final d in {for (final s in slots) DateTime(s.year, s.month, s.day)}) ...[
          Padding(padding: const EdgeInsets.fromLTRB(0, 20, 0, 10), child: Text(day(d), style: const TextStyle(fontWeight: FontWeight.w700))),
          Wrap(spacing: 8, runSpacing: 8, children: [
            for (final s in slots)
              if (s.day == d.day)
                Pressable(
                  onTap: () => Navigator.pop(context, (s,)),
                  child: Container(
                    width: 96,
                    padding: const EdgeInsets.symmetric(vertical: 11),
                    alignment: Alignment.center,
                    decoration: BoxDecoration(color: s == _due ? context.c.brandSoft : context.c.surface, borderRadius: BorderRadius.circular(14), border: Border.all(color: s == _due ? context.c.brand : context.c.line)),
                    child: Text(clock(s), style: const TextStyle(fontWeight: FontWeight.w600)),
                  ),
                ),
          ]),
        ],
      ]),
      tall: true,
    );
    if (picked != null) setState(() => _due = picked.$1);
  }

  Future<void> _send() async {
    final shop = context.readShop;
    final q = quote;
    if (q == null || _sending) return;
    setState(() => _sending = true);
    try {
      final order = await shop.placeOrder(pickup: _pickup, total: q.total, note: _note.text.trim(), dueAt: _due);
      HapticFeedback.heavyImpact();
      if (!mounted) return;
      final nav = Navigator.of(context)..popUntil((r) => r.isFirst);
      nav.push(MaterialPageRoute<void>(builder: (_) => TrackingPage(order: order, celebrate: true)));
    } on ApiError catch (e) {
      if (!mounted) return;
      toast(context, e.message, bad: true);
      if (!e.offline) setState(() => askAgain(now: true)); // prices may have moved: show the new ones
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final c = context.c;
    final store = shop.cartStore;
    if (store == null) return const Scaffold(body: SizedBox());
    final q = quote;
    final address = shop.addresses.isEmpty ? null : shop.address;
    final waiting = !_pickup && address == null;
    return Scaffold(
      appBar: AppBar(title: const Text('تأكيد الطلب')),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 6, 20, 24), children: [
        Segments(labels: const ['توصيل', 'أستلمه من المحل'], value: _pickup ? 1 : 0, onChanged: (v) {
          setState(() => _pickup = v == 1);
          askAgain();
        }),
        const SizedBox(height: 16),
        AnimatedSwitcher(
          duration: const Duration(milliseconds: 260),
          child: _pickup
              ? Panel(key: const ValueKey('pickup'), child: Row(children: [const Art('store', size: 44), const SizedBox(width: 12), Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(store.name, style: const TextStyle(fontWeight: FontWeight.w700)), Text(store.address ?? 'اتصل بالمحل حتى تعرف مكانه', style: TextStyle(color: c.muted, fontSize: 13))]))]))
              : address == null
                  ? SizedBox(key: const ValueKey('none'), width: double.infinity, child: QuietButton('ضيف عنوان التوصيل', height: 64, icon: Icons.add_location_alt_outlined, color: c.brand, onTap: () => go<void>(context, AddressPage(address: shop.guestSpot))))
                  : AddressTile(address, key: ValueKey(address.id), onTap: () => pickAddress(context), trailing: Text('تغيير', style: TextStyle(color: c.brand, fontWeight: FontWeight.w600))),
        ),
        const SizedBox(height: 12),
        Pressable(
          onTap: _pickTime,
          child: Panel(
            padding: const EdgeInsets.all(13),
            child: Row(children: [
              const Art('clock', size: 40),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(_due == null ? 'بأسرع وقت' : '${day(_due!)}، ${clock(_due!)}', style: const TextStyle(fontWeight: FontWeight.w700)),
                  Text(_due == null ? (_pickup ? 'يجهز خلال ${store.eta.$1} إلى ${store.eta.$2} دقيقة' : 'تجهيز ${store.eta.$1} إلى ${store.eta.$2} دقيقة، وبعدها الطريق') : 'طلب مجدول', style: TextStyle(color: c.muted, fontSize: 13)),
                ]),
              ),
              Text('تغيير', style: TextStyle(color: c.brand, fontWeight: FontWeight.w600)),
            ]),
          ),
        ),
        const SizedBox(height: 12),
        Panel(
          padding: const EdgeInsets.all(13),
          child: Row(children: [
            const Art('money', size: 40),
            const SizedBox(width: 12),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [const Text('كاش عند الاستلام', style: TextStyle(fontWeight: FontWeight.w700)), Text(_pickup ? 'تدفع بالمحل' : 'تدفع للسايق من يوصل', style: TextStyle(color: c.muted, fontSize: 13))])),
            Icon(Icons.check_circle_rounded, color: c.success),
          ]),
        ),
        const SizedBox(height: 12),
        TextField(controller: _note, maxLength: 300, minLines: 1, maxLines: 3, decoration: InputDecoration(hintText: _pickup ? 'ملاحظة للمحل' : 'ملاحظة للسايق أو المحل', counterText: '', prefixIcon: const Icon(Icons.edit_note_rounded))),
        const SizedBox(height: 22),
        Totals(quote: q, subtotal: shop.subtotal, busy: quoting, pickup: _pickup),
      ]),
      bottomNavigationBar: BottomBox(
        problem: quoteError?.message ?? q?.problem,
        child: MainButton(
          waiting ? 'ضيف العنوان أول' : 'أكد الطلب',
          trailing: q == null || waiting ? null : money(q.total),
          busy: _sending || (quoting && q == null),
          onTap: waiting ? () => go<void>(context, AddressPage(address: shop.guestSpot)) : quoteError != null || q?.problem != null || quoting ? null : _send,
        ),
      ),
    );
  }
}

/// Two or three choices with a thumb that slides between them.
class Segments extends StatelessWidget {
  const Segments({super.key, required this.labels, required this.value, required this.onChanged});
  final List<String> labels;
  final int value;
  final ValueChanged<int> onChanged;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Container(
      height: 50,
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(color: c.sunken, borderRadius: BorderRadius.circular(17)),
      child: Stack(children: [
        AnimatedAlign(
          alignment: AlignmentDirectional(labels.length == 1 ? 0 : -1 + 2 * value / (labels.length - 1), 0),
          duration: const Duration(milliseconds: 280),
          curve: Curves.easeOutCubic,
          child: FractionallySizedBox(widthFactor: 1 / labels.length, heightFactor: 1, child: DecoratedBox(decoration: BoxDecoration(color: c.surface, borderRadius: BorderRadius.circular(13), boxShadow: [BoxShadow(color: c.shadow, blurRadius: 8, offset: const Offset(0, 2))]))),
        ),
        Row(children: [
          for (final (i, l) in labels.indexed)
            Expanded(
              child: Semantics(
                selected: i == value,
                button: true,
                child: GestureDetector(
                  behavior: HitTestBehavior.opaque,
                  onTap: () {
                    HapticFeedback.selectionClick();
                    onChanged(i);
                  },
                  child: Center(child: AnimatedDefaultTextStyle(duration: const Duration(milliseconds: 200), style: TextStyle(fontFamily: 'Plex', fontSize: 14.5, fontWeight: FontWeight.w700, color: i == value ? c.brand : c.muted), child: Text(l, maxLines: 1, overflow: TextOverflow.ellipsis))),
                ),
              ),
            ),
        ]),
      ]),
    );
  }
}
