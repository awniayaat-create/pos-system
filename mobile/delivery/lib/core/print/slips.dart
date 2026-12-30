import '../api.dart';
import '../config.dart';
import '../format.dart';
import '../models.dart';
import 'slip.dart';

/// Digits and Latin letters keep their order inside Arabic text.
String _ltr(String s) => '\u2066$s\u2069';

/// An order: for the kitchen (what to make, large, no prices) or for the customer (with the bill).
Slip orderSlip(Order o, {bool kitchen = false}) => Slip('${o.number}${kitchen ? '-kitchen' : ''}', [
      Words(o.storeName, size: kitchen ? 1.1 : 1.5, bold: true, center: true),
      if (!kitchen && o.storePhone != null) Words(_ltr(o.storePhone!), center: true),
      Words(_ltr(o.number), size: 1.7, bold: true, center: true),
      Words(o.errand ? 'فزعة' : o.pickup ? 'يستلمه الزبون' : 'توصيل', size: 1.2, bold: true, center: true),
      Words('${day(o.placedAt)} ${clock(o.placedAt)}', center: true),
      if (o.dueAt != null) Words('لموعد: ${day(o.dueAt!)} ${clock(o.dueAt!)}', bold: true, center: true),
      const Rule(),
      for (final l in o.lines) ...[
        if (kitchen) Words('${l.quantity} × ${l.name}', size: 1.45, bold: true) else Pair('${l.quantity} × ${l.name}', money(l.unitPrice * l.quantity, unit: false), bold: true),
        if (l.options.isNotEmpty) Words(l.options.map((e) => e.name).join('، '), size: kitchen ? 1.2 : .9, indent: 1),
        if (l.note != null) Words('* ${l.note}', size: kitchen ? 1.25 : .95, bold: true, indent: 1),
      ],
      if (o.errandWhat != null) Words(o.errandWhat!, bold: true),
      if (o.note != null) ...[const Gap(), Words('ملاحظة: ${o.note}', size: kitchen ? 1.25 : 1, bold: true)],
      const Rule(),
      if (!kitchen) ...[
        if (o.subtotal != o.total) Pair('الأصناف', money(o.subtotal, unit: false)),
        if (o.discount > 0) Pair('خصم', _ltr('-${money(o.discount, unit: false)}')),
        if (o.fee > 0) Pair('التوصيل', money(o.fee, unit: false)),
        Pair('المجموع', money(o.total), size: 1.35, bold: true),
        const Rule(),
        if (o.customerName != null) Words('الزبون: ${o.customerName}', bold: true),
        if (o.customerPhone != null) Words('الهاتف: ${_ltr(o.customerPhone!)}'),
        if (o.address != null) Words('العنوان: ${o.address}'),
        const Gap(),
        const Words('$appName · بالعافية', size: .9, center: true),
      ] else if (o.customerName != null)
        Words(o.customerName!),
    ]);

/// What a driver leaves with the customer.
Slip runSlip(Run r) => Slip(r.number, [
      Words(r.pickupName ?? 'فزعة', size: 1.4, bold: true, center: true),
      Words(_ltr(r.number), size: 1.6, bold: true, center: true),
      const Rule(),
      for (final l in r.lines) Words('${l.quantity} × ${l.name}', bold: true),
      if (r.errandWhat != null) Words(r.errandWhat!, bold: true),
      const Rule(),
      if (r.fee > 0) Pair('التوصيل', money(r.fee, unit: false)),
      Pair('المجموع', money(r.total), size: 1.35, bold: true),
      if (r.prepaid) const Words('مدفوع', bold: true),
      const Rule(),
      if (r.customerName != null) Words('الزبون: ${r.customerName}'),
      if (r.customerPhone != null) Words('الهاتف: ${_ltr(r.customerPhone!)}'),
      if (r.address != null) Words('العنوان: ${r.address}'),
      const Gap(),
      const Words(appName, size: .9, center: true),
    ]);

/// A store's account for one month: a table on A4, line by line on a roll.
Slip duesSlip(String store, Json d, String month, {required bool wide}) {
  int n(String k) => (d[k] as num).round();
  String kind(Json r) => switch (r['kind']) { 'sale' => 'طلب ${_ltr('${r['number'] ?? ''}')}', 'payment' => 'دفعة', _ => 'تصحيح' };
  String sum(Object? v) => _ltr(money((v as num).round(), unit: false));
  String on(Json r) => dateOf(DateTime.parse('${r['at']}').toLocal().toIso8601String().substring(0, 10));
  final rows = (d['rows'] as List).cast<Json>().reversed;
  return Slip('dues-${d['month']}', [
    Words(store, size: 1.5, bold: true, center: true),
    Words('كشف حساب $month', size: 1.15, center: true),
    const Rule(),
    Pair('رصيد قبل الشهر', sum(d['before'])),
    Pair('المبيعات (${d['orders']} طلب)', sum(d['sales'])),
    Pair('العمولة', sum(d['commission'])),
    Pair('المدفوع للمحل', sum(d['paid'])),
    Pair(n('balance') < 0 ? 'مطلوب من المحل اليوم' : 'مستحق للمحل اليوم', money(n('balance').abs()), size: 1.2, bold: true),
    const Rule(),
    if (wide) ...[
      const Cells(['التاريخ', 'الحركة', 'المبيعات', 'العمولة', 'الصافي', 'ملاحظة'], [3, 4, 3, 3, 3, 4], bold: true),
      for (final r in rows) Cells([on(r), kind(r), r['kind'] == 'sale' ? sum(r['sales']) : '', r['kind'] == 'sale' ? sum(r['commission']) : '', sum(r['amount']), r['cash_at_store'] == true ? 'الدفع بالمحل' : '${r['note'] ?? ''}'], const [3, 4, 3, 3, 3, 4]),
    ] else
      for (final r in rows) Pair('${on(r)} ${kind(r)}', sum(r['amount'])),
    const Gap(),
    const Words(partnerName, size: .9, center: true),
  ]);
}

/// To see that the printer, the paper and the letters are right.
Slip testSlip(String name) => Slip('test', [
      const Words(partnerName, size: 1.5, bold: true, center: true),
      Words(name, center: true),
      const Rule(),
      const Pair('2 × كباب عراقي', '18,000', bold: true),
      const Words('بدون بصل', size: .9, indent: 1),
      const Pair('المجموع', '18,000 د.ع', size: 1.35, bold: true),
      const Rule(),
      const Words('إذا تقرا هذا الكلام كامل، الطابعة جاهزة.', center: true),
    ]);
