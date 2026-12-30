import 'dart:convert';
import 'dart:typed_data';

import '../core/api.dart';

/// The demo's new shop: its owner fills it in, asks to open, and a few seconds later the management says yes.
class DemoSeller {
  DemoSeller(this.now);
  final DateTime Function() now;
  static const _id = 90;
  int _next = 900;
  DateTime? _asked;

  late final _store = <String, dynamic>{
    'id': _id, 'name': 'مشويات أبو علي', 'kind': 'restaurant', 'tags': ['مشويات'], 'art': 'chicken', 'color': '#B3422B', 'description': null, 'logo': null, 'cover': null, 'phone': '07701234567', 'address': null, 'lat': null, 'lng': null,
    'min_order': 5000, 'fee': 1000, 'eta': [20, 40], 'open': false, 'paused': false, 'opens_at': null, 'hours': null, 'rating_count': 0, 'active': false, 'partner': true, 'trusted': false, 'commission': 10, 'change': null,
  };
  late final _items = <Json>[
    _new({'name': 'كباب عراقي', 'section': 'المشويات', 'description': 'أربع أشياش مع خبز وطماطة مشوية', 'price': 9000, 'sizes': []}),
    _new({'name': 'تكة دجاج', 'section': 'المشويات', 'description': null, 'price': 7000, 'sizes': [{'name': 'نفر', 'price': 7000}, {'name': 'نفرين', 'price': 13000}]}, reason: 'الصورة مو واضحة، صورها من قريب.'),
  ];

  Json _new(Json wants, {String? reason}) => {'id': null, 'available': true, 'popular': false, 'change': {'id': ++_next, 'kind': 'item', 'target_id': null, 'state': reason == null ? 'pending' : 'rejected', 'reason': reason, 'rev': 1}, 'image': null, ...wants};

  Json get listed {
    _tick();
    final open = [for (final i in _items) if (i['change'] != null) (i['change'] as Json)['state'], if (_store['change'] != null) 'pending'];
    return {..._store, 'review': {'pending': open.where((s) => s == 'pending').length, 'rejected': open.where((s) => s == 'rejected').length}, 'open_requested': _asked != null};
  }

  Json get mine {
    _tick();
    final wants = (_store['change'] as Json?)?['wants'] as Json? ?? const {};
    Object? has(String k) => _store[k] ?? wants[k];
    return {
      'store': _store,
      'sections': [for (final (i, name) in {for (final x in _items) if (x['id'] != null) '${x['section']}'}.indexed) {'id': 910 + i, 'name': name, 'change': null}],
      'items': _items,
      'steps': {'items': _items.length >= 3, 'logo': has('logo') != null, 'place': has('lat') != null, 'phone': true, 'hours': _store['hours'] != null},
      'open_requested': _asked != null,
    };
  }

  /// The management looks at it: everything that waits goes live.
  void _tick() {
    if (_asked == null || now().difference(_asked!).inSeconds < 12) return;
    _asked = null;
    _store
      ..addAll((_store['change'] as Json?)?['wants'] as Json? ?? const {})
      ..['change'] = null
      ..['active'] = true
      ..['open'] = true;
    for (final i in _items.where((i) => i['change'] != null)) {
      final wants = (i['change'] as Json)['wants'] as Json?;
      i
        ..addAll(wants ?? const {})
        ..['id'] ??= ++_next
        ..['change'] = null;
    }
  }

  static Object? _list(Object? v) => v is String ? jsonDecode(v) : v;
  static String _seen(Object? bytes) => 'data:image/jpeg;base64,${base64Encode(bytes! as Uint8List)}';

  /// Null when the way is unknown.
  Object? answer(String method, List<String> p, Json b) {
    switch (p) {
      case ['mine']:
        break;
      case ['items'] when method == 'POST':
        final sizes = _list(b['sizes']) as List? ?? const [];
        final old = _items.where((i) => b['product_id'] != null ? i['id'] == b['product_id'] : b['change_id'] != null && (i['change'] as Json?)?['id'] == b['change_id']).firstOrNull;
        final wants = <String, dynamic>{
          'name': b['name'], 'section': b['section'], 'description': '${b['description']}'.isEmpty ? null : b['description'], 'sizes': sizes,
          'price': sizes.isEmpty ? b['price'] : [for (final s in sizes) (s as Map)['price'] as int].reduce((x, y) => x < y ? x : y), 'image': b['photo'] is Uint8List ? _seen(b['photo']) : old?['image'],
        };
        if (old == null) {
          _items.add(_new(wants));
        } else if (old['id'] == null) {
          old.addAll(_new(wants));
        } else {
          old['change'] = {..._new(wants)['change'] as Json, 'target_id': old['id'], 'wants': wants};
        }
      case ['items', final id]:
        _items.removeWhere((i) => '${i['id']}' == id);
      case ['changes', final id]:
        _items.removeWhere((i) => i['id'] == null && '${(i['change'] as Json)['id']}' == id);
        for (final i in _items.where((i) => '${(i['change'] as Json?)?['id']}' == id)) {
          i['change'] = null;
        }
      case ['sections', final id]:
        final from = {for (final x in _items) if (x['id'] != null) '${x['section']}'}.elementAt(int.parse(id) - 910);
        for (final i in _items.where((i) => i['section'] == from)) {
          i['section'] = b['name'];
        }
      case ['details']:
        for (final k in ['phone', 'min_order', 'hours']) {
          if (b.containsKey(k)) _store[k] = k == 'hours' ? _list(b[k]) : b[k];
        }
        if (b['prep_min'] != null) _store['eta'] = [b['prep_min'], b['prep_max']];
        final wants = {
          ...?(_store['change'] as Json?)?['wants'] as Json?,
          for (final k in ['name', 'description', 'address', 'lat', 'lng']) if (b.containsKey(k) && b[k] != _store[k] && !(b[k] == '' && _store[k] == null)) k: b[k],
          for (final k in ['logo', 'cover']) if (b[k] != null) k: _seen(b[k]),
        };
        if (wants.isNotEmpty) _store['change'] = {'id': ++_next, 'kind': 'store', 'state': 'pending', 'reason': null, 'rev': 1, 'wants': wants};
      case ['open']:
        _asked ??= now();
      case ['import']:
        const rows = [('لبلبي', 'المقبلات', 2000), ('حمص بطحينة', 'المقبلات', 3000), ('كص لحم', 'المشويات', 8000), ('عصير برتقال', 'العصائر', 2500)];
        if ('${b['save']}' == '1') _items.addAll([for (final (name, section, price) in rows) _new({'name': name, 'section': section, 'description': null, 'price': price, 'sizes': []})]);
        return {
          'rows': [
            for (final (i, (name, section, price)) in rows.indexed) {'line': i + 2, 'state': 'new', 'name': name, 'section': section, 'price': price, 'sizes': [], 'error': null},
            {'line': 6, 'state': 'error', 'name': 'شاي', 'section': '', 'price': 0, 'sizes': [], 'error': 'السعر ناقص أو مو رقم.'},
          ],
          'counts': {'new': rows.length, 'changed': 0, 'same': 0, 'error': 1},
        };
      case ['dues']:
        final t = now();
        final this_ = '${t.year}-${t.month.toString().padLeft(2, '0')}';
        final sales = b['month'] == null || b['month'] == this_ ? const [(24000, 0, false), (18000, 1, true), (31500, 1, false), (12000, 2, false)] : const <(int, int, bool)>[];
        final rows = [
          for (final (i, (sum, ago, store)) in sales.indexed)
            {'id': 20 - i, 'kind': 'sale', 'number': 'WM-${410 - i}', 'sales': sum, 'commission': sum ~/ 10, 'amount': store ? -sum ~/ 10 : sum - sum ~/ 10, 'cash_at_store': store, 'note': null, 'at': t.subtract(Duration(days: ago, hours: 1)).toUtc().toIso8601String()},
          if (sales.isNotEmpty) {'id': 2, 'kind': 'payment', 'number': null, 'sales': 0, 'commission': 0, 'amount': -25000, 'cash_at_store': false, 'note': 'نقداً', 'at': t.subtract(const Duration(days: 2, hours: 3)).toUtc().toIso8601String()},
        ];
        int sum(String k, String kind) => rows.where((r) => r['kind'] == kind).fold(0, (s, r) => s + (r[k]! as int));
        return {'month': b['month'] ?? this_, 'commission_percent': 10, 'balance': 33950, 'before': 0, 'orders': sales.length, 'sales': sum('sales', 'sale'), 'commission': sum('commission', 'sale'), 'paid': -sum('amount', 'payment'), 'cash_at_store': 18000, 'rows': rows};
      default:
        return null;
    }
    return mine;
  }

  /// Sold out and back, from the same switch as every store's.
  bool available(String id, bool on) {
    for (final i in _items.where((i) => '${i['id']}' == id)) {
      i['available'] = on;
    }
    return on;
  }
}
