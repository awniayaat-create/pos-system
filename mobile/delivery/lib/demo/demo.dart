import 'dart:convert';
import 'dart:math' as math;

import 'package:flutter/services.dart';
import 'package:latlong2/latlong.dart';

import '../core/api.dart';
import 'seller.dart';

/// Answers the API inside the app, so both apps can be tried with no server: `--dart-define=DEMO=true`.
/// Orders move by themselves with the clock; nothing leaves the phone.
class DemoServer implements Transport {
  DemoServer({this.now = DateTime.now, this.delay = const Duration(milliseconds: 350)});
  final DateTime Function() now;
  final Duration delay;

  late final List<Json> _stores;
  late final List<Json> _banners;
  final _menus = <int, List<Json>>{};
  final _items = <int, Json>{};
  bool _ready = false;

  final _account = <String, dynamic>{'id': 1, 'name': 'زبون وميض', 'phone': '07700000000', 'verified': true};
  final _addresses = <Json>[];
  final _favorites = <int>{1};
  final _orders = <Json>[];
  final _codes = <String>{};
  int _next = 100;

  Future<void> _load() async {
    if (_ready) return;
    _ready = true;
    final data = jsonDecode(await rootBundle.loadString('assets/demo/demo.json')) as Json;
    var id = 0, product = 0, option = 1000;
    _stores = [
      for (final s in (data['stores'] as List).cast<Json>())
        {
          for (final k in ['name', 'kind', 'tags', 'description', 'art', 'color', 'phone', 'address', 'lat', 'lng', 'min_order', 'free_over', 'rating_count', 'hours']) k: s[k],
          'id': ++id,
          'featured': s['is_featured'],
          'fee': s['delivery_fee'],
          'per_km': s['fee_per_km'],
          'max_km': s['max_km'],
          'eta': [s['prep_min'], s['prep_max']],
          'rating': ((s['rating_sum'] as int) / (s['rating_count'] as int) * 10).round() / 10,
          'open': id != 6, // one closed place, to show how it looks
          'paused': false,
          'opens_at': id == 6 ? '16:00' : null,
          'offer': id == 1 ? {'percent': 20, 'min': 0, 'max': 5000} : id == 3 ? {'percent': 15, 'min': 10000, 'max': 0} : null,
          'menu': s['menu'],
        },
    ];
    List<Json> groups(String art) => switch (art) {
          'burger' => [
              {'id': ++option, 'name': 'الخبز', 'min': 1, 'max': 1, 'options': [for (final (n, p) in const [('عادي', 0), ('بريوش', 500), ('أسمر', 250)]) {'id': ++option, 'name': n, 'price': p}]},
              {'id': ++option, 'name': 'إضافات', 'min': 0, 'max': 3, 'options': [for (final (n, p) in const [('جبن شيدر', 750), ('بيض', 500), ('هالبينو', 500), ('شريحة لحم إضافية', 2000)]) {'id': ++option, 'name': n, 'price': p}]},
            ],
          'wrap' => [
              {'id': ++option, 'name': 'الصوص', 'min': 0, 'max': 2, 'options': [for (final (n, p) in const [('ثوم', 0), ('طحينة', 0), ('حار', 0), ('عمبة', 0)]) {'id': ++option, 'name': n, 'price': p}]},
            ],
          _ => [],
        };
    for (final s in _stores) {
      var section = 0;
      _menus[s['id'] as int] = [
        for (final e in (s.remove('menu') as Json).entries)
          {
            'id': (s['id'] as int) * 100 + ++section,
            'name': e.key,
            'items': [
              for (final i in (e.value as List).cast<List>())
                _items[++product] = {
                  'id': product,
                  'name': i[0],
                  'price': i[1],
                  'description': i[2],
                  'art': i[3],
                  'popular': i.length > 4 && i[4] == true,
                  'available': true,
                  'image': null,
                  'variants': i[3] == 'pizza'
                      ? [for (final (n, x) in const [('صغير', 0), ('وسط', 3000), ('كبير', 6000)]) _items[++product] = {'id': product, 'name': n, 'full_name': '${i[0]} $n', 'price': (i[1] as int) + x, 'available': true, 'groups': <Json>[]}]
                      : <Json>[],
                  'groups': groups('${i[3]}'),
                },
            ],
          },
      ];
    }
    _banners = [
      for (final b in (data['banners'] as List).cast<Json>()) {...b, 'image': null, 'store_id': _stores.where((s) => s['name'] == b['store']).firstOrNull?['id']},
    ];
    _seedPartner();
  }

  @override
  Future<({int status, Json body})> send(String method, String path, {Json? body, String? token, Upload? file}) async {
    await _load();
    await Future<void>.delayed(delay);
    try {
      final uri = Uri.parse(path);
      final answer = _answer(method, uri.pathSegments, uri.queryParameters, file == null ? body ?? const {} : {...?body, 'photo': true, file.field: uri.pathSegments.first == 'partner' ? file.bytes : true});
      // Through JSON, like a real answer: no screen can touch the demo's own data.
      return (status: 200, body: jsonDecode(jsonEncode(answer)) as Json);
    } on _No catch (e) {
      return (status: e.status, body: {'message': e.message, 'reason': e.reason});
    }
  }

  Object _answer(String method, List<String> p, Map<String, String> q, Json b) {
    final way = p.join('/');
    if (p.first == 'market') return _market(method, p.sublist(1), q, b);
    if (p.first == 'driver') return _driver(p.sublist(1), b);
    if (p.first == 'partner') return _partner(method, p.sublist(1), {...q, ...b});
    return switch (way) {
      'auth/token' => method == 'POST' ? {'token': 'demo'} : {'ok': true},
      'me' => {'name': const {'driver': 'علي السايق', 'seller': 'أبو علي'}[_role] ?? 'برغر القلعة', 'role': _role},
      _ => throw const _No('ما موجود', 404),
    };
  }

  // ---- The customers' side

  Object _market(String method, List<String> p, Map<String, String> q, Json b) {
    final lat = double.tryParse(q['lat'] ?? ''), lng = double.tryParse(q['lng'] ?? '');
    switch (p) {
      case ['auth', 'code']:
        return {'required': false};
      case ['auth', _]:
        if ('${b['phone']}'.length < 10) throw const _No('اكتب رقم موبايل صحيح', 422);
        if ('${b['password']}'.length < 6) throw const _No('كلمة السر 6 حروف أو أكثر', 422);
        _account['phone'] = b['phone'];
        if (b['name'] != null) _account['name'] = b['name'];
        return {'token': 'demo', 'account': _account};
      case ['home']:
        final stores = [for (final s in _stores) _seen(s, lat, lng)];
        stores.sort((a, x) => (x['open'] == true ? 1 : 0) - (a['open'] == true ? 1 : 0));
        return {
          'stores': stores,
          'banners': _banners,
          'tags': {for (final s in _stores) ...(s['tags'] as List)}.toList(),
          'popular': _mixed([for (final s in _stores) _itemsOf(s).where((i) => i['popular'] == true).take(3).toList()]),
          'config': {'currency': 'IQD', 'decimals': 0, 'support_phone': '07700000000', 'errands': true, 'services': {'jobs': true, 'join': true, 'wheel': true, 'points': true, 'invite': true, 'repeat': true}, 'map_tiles': 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', 'center': [35.4681, 44.3922]},
        };
      case ['search']:
        final needle = _plain(q['q'] ?? '');
        return {
          'stores': [for (final s in _stores) if (_plain('${s['name']} ${(s['tags'] as List).join(' ')}').contains(needle)) _seen(s, lat, lng)],
          'items': [for (final s in _stores) ..._itemsOf(s).where((i) => _plain('${i['name']} ${i['description']}').contains(needle))],
        };
      case ['stores', final id]:
        return {'store': _seen(_store(id), lat, lng), 'sections': _menus[int.parse(id)]};
      case ['stores', final id, 'quote']:
        return {'quote': _quote(_store(id), b)};
      case ['stores', final id, 'favorite']:
        b['on'] == true ? _favorites.add(int.parse(id)) : _favorites.remove(int.parse(id));
        return {'favorites': _favorites.toList()};
      case ['stores', final id, 'orders']:
        return {'order': _place(_store(id), b)};
      case ['me']:
        if (method == 'PUT') _account['name'] = b['name'];
        if (method == 'DELETE') {
          _orders.clear();
          _addresses.clear();
        }
        return {'account': _account, 'addresses': _addresses, 'favorites': _favorites.toList(), 'codes': _own, 'unread': _told().where((n) => n['read'] != true).length};
      case ['logout']:
        return {'ok': true};
      case ['addresses', ...final rest]:
        return _address(method, rest, b);
      case ['errands', 'quote']:
        return {'quote': _errandQuote(b)};
      case ['errands']:
        final fee = _errandQuote(b)['fee'] as int;
        final to = b['dropoff'] as Json;
        return {'order': _add({'kind': 'errand', 'store': null, 'pickup': false, 'lines': [], 'subtotal': 0, 'delivery_fee': fee, 'total': fee, 'address': to['address'], 'lat': to['lat'], 'lng': to['lng'], 'errand': {'type': b['type'], 'what': b['what'], 'pickup': b['pickup'], 'dropoff': to}})};
      case ['orders']:
        return {'orders': [for (final o in _orders.reversed) _live(o)]};
      case ['orders', final uuid]:
        return {'order': _live(_order(uuid))};
      case ['orders', final uuid, 'problem']:
        _order(uuid)['problem'] = {'kind': b['kind'], 'note': b['note'], 'photo': b['photo'] == true, 'said': now().toIso8601String()};
        return {'order': _live(_order(uuid))};
      case ['orders', final uuid, 'repeat', 'quote']:
        return {'quote': _again(_order(uuid), b)};
      case ['orders', final uuid, 'repeat']:
        final o = _order(uuid);
        final to = _addresses.where((a) => a['id'] == b['address_id']).firstOrNull;
        _repeats.add({
          'id': ++_next, 'summary': [for (final l in (o['lines'] as List).cast<Json>()) (l['quantity'] as int) > 1 ? '${l['quantity']} × ${l['name']}' : l['name']].join('، '),
          'days': b['days'], 'time': b['time'], 'total': b['total'], 'pickup': o['pickup'], 'is_active': true, 'problem': null, 'store': o['store'], 'address': to?['full'],
        });
        return {'id': _next, 'repeats': _repeatsNow()};
      case ['repeats']:
        return {'repeats': _repeatsNow()};
      case ['repeats', final id]:
        method == 'DELETE' ? _repeats.removeWhere((r) => '${r['id']}' == id) : _repeats.firstWhere((r) => '${r['id']}' == id).addAll(b);
        return {'repeats': _repeatsNow()};
      case ['notices', ...final rest]:
        if (rest.isNotEmpty) _readUpTo = math.max(_readUpTo, b['up_to'] as int);
        final all = _told();
        return {'notices': all, 'unread': all.where((n) => n['read'] != true).length};
      case ['invite']:
        return {'code': 'H7KQ2M', 'amount': 2000, 'min_order': 10000, 'friends': 2, 'rewarded': 1};
      case ['orders', final uuid, 'cancel']:
        final o = _order(uuid);
        if (_live(o)['state'] != 'new') throw const _No('المطعم بدأ بطلبك: اتصل بيهم إذا تريد تغيره.', 409);
        o['cancelled'] = now().toIso8601String();
        o['cancel_reason'] = b['reason'];
        return {'order': _live(o)};
      case ['wheel']:
        return {'prizes': _prizes, 'today': _spun, 'next_at': DateTime(now().year, now().month, now().day + 1).toUtc().toIso8601String(), 'code_days': 7};
      case ['wheel', 'spin']:
        if (_spun == null) {
          final prize = _prizes[math.Random().nextInt(4) * 2 + 1]; // the demo is generous
          final points = prize['points'] as int? ?? 0;
          if (points > 0) _points.add({'points': points, 'reason': 'wheel', 'at': now().toUtc().toIso8601String()});
          _spun = {'prize_id': prize['id'], 'label': prize['label'], 'kind': prize['kind'], 'points': points, 'code': prize['kind'] == 'code' ? _issue('توصيل مجاني') : null};
        }
        return {'spin': _spun, 'codes': _own};
      case ['points']:
        return _pointsNow();
      case ['points', 'redeem']:
        if ((_pointsNow()['balance'] as int) < 100) throw const _No('نقاطك بعدها ما تكفي.', 422, 'points');
        _points.add({'points': -100, 'reason': 'reward', 'at': now().toUtc().toIso8601String()});
        return {'code': _issue('توصيل مجاني بنقاطك'), ..._pointsNow()};
      case ['workers']:
        final needle = _plain(q['q'] ?? '');
        return {
          'workers': [for (final w in _workers) if ((q['trade'] == null || q['trade'] == w['trade']) && _plain('${w['name']} ${w['trade_label']} ${w['city']}').contains(needle)) w],
          'more': false,
          'trades': _trades(),
          'offered': [for (final w in _workers) w['trade']],
        };
      case ['workers', _, 'contact']:
        throw const _No('هذا ملف تجريبي وما بيه رقم هاتف.', 409);
      case ['workers', _, 'report']:
        return {'ok': true};
      case ['worker']:
        if (method == 'DELETE') _worker = null;
        if (method == 'PUT') {
          if (b['trade'] == null) throw const _No('اختار مهنتك', 422, 'trade');
          if ((b['age'] as int? ?? 0) < 18) throw const _No('العمر لازم 18 أو أكثر', 422, 'age');
          _worker = {...b, 'state': 'pending'};
        }
        return {'worker': _worker, 'trades': _trades()};
      case ['applications']:
        if (method == 'POST') {
          if (b['kind'] == 'driver' && b['vehicle'] == null) throw const _No('اختار وسيلة النقل', 422, 'vehicle');
          if (b['kind'] == 'store' && '${b['business'] ?? ''}'.isEmpty) throw const _No('اكتب اسم المحل', 422, 'business');
          _joins
            ..removeWhere((a) => a['kind'] == b['kind'])
            ..insert(0, {...b, 'state': 'new'});
        }
        return {'applications': _joins};
      case ['orders', final uuid, 'rate']:
        final o = _order(uuid)..['stars'] = b['stars']..['driver_stars'] = b['driver_stars'];
        return {'order': _live(o)};
    }
    throw const _No('ما موجود', 404);
  }

  // ---- After the order
  final _repeats = <Json>[];
  int _readUpTo = 0;

  Json _again(Json o, Json b) {
    final to = _addresses.where((a) => a['id'] == b['address_id']).firstOrNull;
    if (o['pickup'] != true && to == null) throw const _No('اختار عنوان التوصيل', 422, 'address');
    return _quote(_store('${(o['store'] as Json)['id']}'), {
      'pickup': o['pickup'], 'lat': to?['lat'], 'lng': to?['lng'],
      'lines': [for (final l in (o['lines'] as List).cast<Json>()) {'product_id': l['product_id'], 'quantity': l['quantity'], 'option_ids': [for (final x in (l['options'] as List).cast<Json>()) x['id']]}],
    });
  }

  List<Json> _repeatsNow() => [
        for (final r in _repeats)
          () {
            final parts = '${r['time']}'.split(':').map(int.parse).toList(), days = (r['days'] as List).cast<int>();
            var at = DateTime(now().year, now().month, now().day, parts[0], parts[1]);
            while (!days.contains(at.weekday % 7) || at.difference(now()).inMinutes < 60) {
              at = DateTime(at.year, at.month, at.day + 1, parts[0], parts[1]);
            }
            return {...r, 'next_at': r['is_active'] == true ? at.toUtc().toIso8601String() : null};
          }(),
      ];

  /// What each order has gone through so far, newest first.
  List<Json> _told() {
    const words = {
      'accepted': 'دا يحضر طلبك',
      'out': 'السايق بالطريق إلك',
      'delivered': 'وصل طلبك',
    };
    final out = <Json>[];
    for (final (i, raw) in _orders.indexed) {
      final o = _live(raw);
      final from = '${(o['store'] as Json?)?['name'] ?? 'فزعتك'}';
      for (final (k, e) in words.entries.indexed) {
        final at = (o['times'] as Json)[e.key];
        if (at == null || (o['pickup'] == true && e.key == 'out')) continue;
        out.add({'id': i * 10 + k + 1, 'kind': e.key, 'title': e.key == 'accepted' ? '$from ${e.value}' : e.value, 'body': e.key == 'delivered' ? 'بالعافية! گلنا شلون كان.' : e.key == 'out' ? '$from · علي السايق' : null, 'order_uuid': o['uuid'], 'at': at});
      }
      if ((o['problem'] as Json?)?['answer'] != null) out.add({'id': i * 10 + 5, 'kind': 'problem', 'title': 'جاوبنا على مشكلتك', 'body': (o['problem'] as Json)['answer'], 'order_uuid': o['uuid'], 'at': now().toUtc().toIso8601String()});
    }
    out.sort((a, b) => (b['id'] as int) - (a['id'] as int));
    return [for (final n in out) {...n, 'read': (n['id'] as int) <= _readUpTo}];
  }

  /// Answered after twenty seconds, with something to make up for it.
  Json? _answered(Json o) {
    final p = o['problem'] as Json?;
    if (p == null || now().difference(DateTime.parse('${p['said']}')).inSeconds < 20) return p == null ? null : {...p, 'state': 'new', 'answer': null, 'code': null};
    p['code'] ??= _issue('تعويض منا', amount: 2000)['code'];
    return {...p, 'state': 'solved', 'answer': 'حقك علينا، حچينا وية المحل وهذا خصم على طلبك الجاي.'};
  }

  // ---- Services
  static const _prizes = <Json>[
    {'id': 1, 'label': 'حظ أوفر', 'kind': 'none'},
    {'id': 2, 'label': '5 نقاط', 'kind': 'points', 'points': 5},
    {'id': 3, 'label': 'حظ أوفر', 'kind': 'none'},
    {'id': 4, 'label': 'توصيل مجاني', 'kind': 'code'},
    {'id': 5, 'label': 'حظ أوفر', 'kind': 'none'},
    {'id': 6, 'label': '10 نقاط', 'kind': 'points', 'points': 10},
    {'id': 7, 'label': 'حظ أوفر', 'kind': 'none'},
    {'id': 8, 'label': '20 نقطة', 'kind': 'points', 'points': 20},
  ];
  static const _workers = <Json>[
    {'id': 1, 'name': 'سيف (نموذج)', 'trade': 'electrician', 'trade_label': 'كهربائي', 'city': 'كركوك، رحيم آوه', 'age': 34, 'experience': 12, 'about': 'تأسيس كهرباء بيوت ومحلات، وتصليح أعطال ومولدات.'},
    {'id': 2, 'name': 'مروة (نموذج)', 'trade': 'designer', 'trade_label': 'مصمم گرافيك', 'city': 'كركوك، حي الواسطي', 'age': 26, 'experience': 4, 'about': 'تصميم شعارات وإعلانات ومنشورات لصفحات المحلات.'},
    {'id': 3, 'name': 'حسين (نموذج)', 'trade': 'cooling', 'trade_label': 'فني تبريد وتكييف', 'city': 'كركوك، طريق بغداد', 'age': 41, 'experience': 18, 'about': 'تصليح سبالت وثلاجات وتعبئة غاز، أجي للبيت.'},
    {'id': 4, 'name': 'نور (نموذج)', 'trade': 'teacher', 'trade_label': 'مدرس خصوصي', 'city': 'كركوك، حي القادسية', 'age': 29, 'experience': 6, 'about': 'دروس رياضيات وفيزياء للمتوسطة والإعدادية.'},
  ];
  Json? _spun, _worker;
  final _joins = <Json>[];
  final _own = <Json>[];
  late final _points = <Json>[for (final d in const [2, 3, 5, 8, 9, 12, 15]) {'points': 10, 'reason': 'order', 'at': now().subtract(Duration(days: d)).toUtc().toIso8601String()}];

  static List<Json> _trades() => [for (final w in _workers) {'key': w['trade'], 'label': w['trade_label']}, {'key': 'plumber', 'label': 'سباك'}, {'key': 'cook', 'label': 'طباخ'}, {'key': 'other', 'label': 'مهنة ثانية'}];

  Json _issue(String title, {int amount = 0}) {
    final code = {'code': 'Q${1000 + _own.length}KRK', 'title': title, 'off': amount, 'min_order': 0, 'ends_on': now().add(const Duration(days: 7)).toIso8601String().substring(0, 10)};
    _own.add(code);
    return code;
  }

  Json _pointsNow() {
    final all = [for (final o in _orders) if (_live(o)['state'] == 'delivered') {'points': 10, 'reason': 'order', 'at': o['placed']}, ..._points]..sort((a, b) => '${b['at']}'.compareTo('${a['at']}'));
    return {'balance': all.fold<int>(0, (s, p) => s + (p['points'] as int)), 'per_order': 10, 'goal': 100, 'code_days': 7, 'codes': _own, 'history': all};
  }

  Json _store(String id) => _stores.firstWhere((s) => '${s['id']}' == id, orElse: () => throw const _No('ما موجود', 404));
  Json _order(String uuid) => _orders.firstWhere((o) => o['uuid'] == uuid, orElse: () => throw const _No('ما موجود', 404));
  List<Json> _itemsOf(Json s) => [
        for (final m in _menus[s['id']]!)
          for (final i in (m['items'] as List).cast<Json>()) {...i, 'store_id': s['id'], 'store_name': s['name'], 'store_open': s['open']},
      ];

  /// One dish of each store in turn.
  static List<Json> _mixed(List<List<Json>> rows) => [for (var i = 0; i < 3; i++) for (final r in rows) if (i < r.length) r[i]];

  static double? _km(Object? lat, Object? lng, Object? lat2, Object? lng2) =>
      [lat, lng, lat2, lng2].every((v) => v is num) ? const Haversine().distance(LatLng((lat as num).toDouble(), (lng as num).toDouble()), LatLng((lat2 as num).toDouble(), (lng2 as num).toDouble())) / 1000 : null;

  int _fee(Json s, double? km) => (s['fee'] as int) + (km != null && km > 3 ? (km - 3).ceil() * (s['per_km'] as int) : 0);

  Json _seen(Json s, double? lat, double? lng) {
    final km = _km(s['lat'], s['lng'], lat, lng);
    return {...s, 'fee': _fee(s, km), 'distance_km': km == null ? null : (km * 10).round() / 10, 'reaches': km == null || km <= (s['max_km'] as int)};
  }

  Json _quote(Json s, Json b) {
    var subtotal = 0;
    for (final l in (b['lines'] as List).cast<Json>()) {
      final item = _items[l['product_id']] ?? (throw const _No('بعض الأصناف مو بالقائمة', 422));
      if (item['available'] != true) throw _No('${item['name']} خلص حالياً', 422, 'sold_out');
      final picked = {...?(l['option_ids'] as List?)};
      var price = item['price'] as int;
      for (final g in (item['groups'] as List).cast<Json>()) {
        for (final o in (g['options'] as List).cast<Json>()) {
          if (picked.contains(o['id'])) price += o['price'] as int;
        }
      }
      subtotal += price * (l['quantity'] as int);
    }
    final pickup = b['pickup'] == true;
    final km = _km(s['lat'], s['lng'], b['lat'], b['lng']);
    final full = pickup ? 0 : _fee(s, km);
    final over = s['free_over'] as int?;
    var fee = over != null && subtotal >= over ? 0 : full;
    final code = '${b['code'] ?? ''}'.trim().toUpperCase();
    final offer = s['offer'] as Json?;
    var off = offer == null || subtotal < (offer['min'] as int) ? 0 : subtotal * (offer['percent'] as int) ~/ 100;
    if (offer != null && (offer['max'] as int) > 0) off = math.min(off, offer['max'] as int);
    off = off ~/ 250 * 250;
    var label = off > 0 ? 'خصم ${offer!['percent']}% على الأكل' : null;
    Json? coupon;
    String? wrong;
    if (code.isNotEmpty) {
      final own = _own.where((c) => c['code'] == code).firstOrNull;
      if (own != null) {
        final amount = own['off'] as int? ?? 0;
        if (amount > 0 && amount <= off) {
          wrong = 'عرض المحل يوفرلك أكثر من هذا الكود.';
        } else {
          coupon = {'code': code, 'title': own['title']};
          amount > 0 ? (off, label) = (math.min(amount, subtotal), '${own['title']}') : fee = 0;
        }
      } else if (code != 'WAMEED') {
        wrong = 'هذا الكود غلط أو انتهى.';
      } else if (_codes.contains(code)) {
        wrong = 'استخدمت هذا الكود من قبل.';
      } else {
        coupon = {'code': code, 'title': 'توصيل مجاني لأول طلب'};
        fee = 0;
      }
    }
    final least = s['min_order'] as int;
    return {
      'subtotal': subtotal,
      'delivery_fee': fee,
      'full_fee': full,
      'discount': off,
      'discount_label': label,
      'total': subtotal - off + fee,
      'free_over': pickup ? null : over,
      'coupon': coupon,
      'coupon_error': wrong,
      'problem': s['open'] != true
          ? {'reason': 'closed', 'message': 'المحل مغلق هسه.'}
          : subtotal < least
              ? {'reason': 'min_order', 'message': 'أقل طلب من هنا $least د.ع.'}
              : !pickup && km != null && km > (s['max_km'] as int)
                  ? {'reason': 'too_far', 'message': 'عنوانك خارج منطقة توصيل هذا المحل.'}
                  : null,
    };
  }

  Json _place(Json s, Json b) {
    final pickup = b['pickup'] == true;
    final to = pickup ? null : _addresses.where((a) => a['id'] == b['address_id']).firstOrNull;
    if (!pickup && to == null) throw const _No('اختار عنوان التوصيل', 422);
    final quote = _quote(s, {...b, 'lat': to?['lat'], 'lng': to?['lng']});
    if (quote['problem'] case final Json problem) throw _No('${problem['message']}', 422, '${problem['reason']}');
    if (quote['coupon'] case final Json used) {
      _own.any((c) => c['code'] == used['code']) ? _own.removeWhere((c) => c['code'] == used['code']) : _codes.add('WAMEED');
    }
    return _add({
      'kind': 'store',
      'store': {for (final k in ['id', 'name', 'art', 'color', 'phone', 'lat', 'lng']) k: s[k], 'logo': null},
      'pickup': pickup,
      'lines': [for (final l in (b['lines'] as List).cast<Json>()) _line(l)],
      'subtotal': quote['subtotal'],
      'discount': quote['discount'],
      'delivery_fee': quote['delivery_fee'],
      'total': quote['total'],
      'address': to?['full'],
      'lat': to?['lat'],
      'lng': to?['lng'],
      'note': b['note'],
      'due_at': b['due_at'],
    });
  }

  Json _line(Json l) {
    final item = _items[l['product_id']]!;
    final picked = {...?(l['option_ids'] as List?)};
    final options = [
      for (final g in (item['groups'] as List).cast<Json>())
        for (final o in (g['options'] as List).cast<Json>())
          if (picked.contains(o['id'])) o,
    ];
    return {'product_id': item['id'], 'name': item['full_name'] ?? item['name'], 'quantity': l['quantity'], 'unit_price': (item['price'] as int) + options.fold<int>(0, (s, o) => s + (o['price'] as int)), 'note': l['note'], 'options': options};
  }

  Json _add(Json order) {
    _next++;
    final o = {...order, 'uuid': 'demo-$_next', 'number': 'WM-$_next', 'placed': now().toIso8601String()};
    _orders.add(o);
    return _live(o);
  }

  /// Where the order is by now: the whole trip takes about a minute and a half.
  Json _live(Json o) {
    final placed = DateTime.parse('${o['placed']}');
    final s = now().difference(placed).inMilliseconds / 1000;
    final errand = o['kind'] == 'errand', pickup = o['pickup'] == true;
    final marks = errand ? (0.0, 0.0, 12.0, 70.0) : pickup ? (8.0, 24.0, 1e9, 60.0) : (8.0, 24.0, 34.0, 95.0);
    final (taken, cooked, left, there) = marks;
    final state = o['cancelled'] != null ? 'cancelled' : s >= there ? 'delivered' : s >= left ? 'out' : s >= cooked ? 'ready' : s >= taken ? 'accepted' : 'new';
    DateTime at(double seconds) => placed.add(Duration(milliseconds: (seconds * 1000).round()));
    final from = errand ? (o['errand'] as Json)['pickup'] as Json : o['store'] as Json;
    final hasRoute = [from['lat'], from['lng'], o['lat'], o['lng']].every((v) => v is num);
    LatLng? rider;
    if (hasRoute && (state == 'out' || state == 'delivered')) {
      final t = ((s - left) / (there - left - 3)).clamp(0.0, 1.0);
      final a = LatLng((from['lat'] as num).toDouble(), (from['lng'] as num).toDouble()), z = LatLng((o['lat'] as num).toDouble(), (o['lng'] as num).toDouble());
      // Along two streets, not across the roofs.
      const corner = .55;
      rider = t < corner ? LatLng(a.latitude + (z.latitude - a.latitude) * t / corner, a.longitude) : LatLng(z.latitude, a.longitude + (z.longitude - a.longitude) * (t - corner) / (1 - corner));
    }
    return {
      ...o,
      'problem': _answered(o),
      'state': state,
      'placed_at': placed.toUtc().toIso8601String(),
      'times': {
        if (!errand && s >= taken) 'accepted': at(taken).toUtc().toIso8601String(),
        if (!errand && s >= cooked) 'ready': at(cooked).toUtc().toIso8601String(),
        if (s >= left) 'out': at(left).toUtc().toIso8601String(),
        if (s >= there) 'delivered': at(there).toUtc().toIso8601String(),
        'cancelled': ?o['cancelled'],
      },
      'arrives_at': state == 'delivered' || state == 'cancelled' ? null : now().add(Duration(minutes: math.max(1, ((there - s) / there * 28).round()))).toUtc().toIso8601String(),
      'can_cancel': state == 'new' || (errand && state == 'ready'),
      'driver': state == 'out' || (state == 'delivered' && !pickup) ? {'name': 'علي السايق', 'phone': '07701112233', 'lat': rider?.latitude, 'lng': rider?.longitude} : null,
    };
  }

  Json _address(String method, List<String> rest, Json b) {
    int? id = rest.isEmpty ? null : int.parse(rest.first);
    if (method == 'DELETE') {
      _addresses.removeWhere((a) => a['id'] == id);
      if (_addresses.isNotEmpty && !_addresses.any((a) => a['is_default'] == true)) _addresses.first['is_default'] = true;
      id = null;
    } else if (rest.length == 2) {
      for (final a in _addresses) {
        a['is_default'] = a['id'] == id;
      }
    } else {
      final row = <String, dynamic>{...b, 'full': [b['area'], b['details']].where((v) => v != null && v != '').join('، ')};
      final base = '${row['label']}';
      for (var n = 2; _addresses.any((a) => a['id'] != id && a['label'] == row['label']); n++) {
        row['label'] = '$base $n';
      }
      if (id == null) {
        id = ++_next;
        _addresses.insert(0, {...row, 'id': id, 'is_default': _addresses.isEmpty});
      } else {
        _addresses.firstWhere((a) => a['id'] == id).addAll(row);
      }
    }
    return {'id': id, 'addresses': _addresses};
  }

  Json _errandQuote(Json b) {
    final a = b['pickup'] as Json? ?? {}, z = b['dropoff'] as Json? ?? {};
    final km = _km(a['lat'], a['lng'], z['lat'], z['lng']);
    return {'fee': 3000 + (km != null && km > 3 ? (km - 3).ceil() * 500 : 0), 'distance_km': km == null ? null : (km * 10).round() / 10, 'problem': null};
  }

  static String _plain(String s) => s.replaceAll(RegExp('[أإآ]'), 'ا').replaceAll('ة', 'ه').replaceAll('ى', 'ي').toLowerCase().trim();

  // ---- The partners' side: a restaurant with orders coming in, and a driver with a pool.

  /// Which partner the demo plays; the sign-in page sets it.
  String _role = 'driver';
  set role(String value) => _role = value;

  final _board = <Json>[];
  final _runs = <Json>[];
  bool _online = false;
  DateTime? _nextOrder;
  int _served = 0;

  static const _people = [
    ('زينب علي', '07701234501', 'حي النصر، زقاق 12، دار 8', 35.4592, 44.3841),
    ('مصطفى كريم', '07701234502', 'حي الواسطي، قرب الجامع', 35.4648, 44.3812),
    ('نور حسين', '07701234503', 'شارع بغداد، عمارة السلام، طابق 2', 35.4601, 44.4012),
    ('أحمد سالم', '07701234504', 'حي الخضراء، دار 21', 35.4745, 44.3862),
  ];

  void _seedPartner() {
    _newOrder(ago: 1);
    _newOrder(ago: 14, state: 'accepted');
    _newOrder(ago: 38, state: 'ready');
    _newOrder(ago: 95, state: 'delivered');
    _newOrder(ago: 150, state: 'delivered');
    _nextOrder = now().add(const Duration(seconds: 25));
  }

  void _newOrder({int ago = 0, String state = 'new'}) {
    final n = _served++;
    final (name, phone, address, lat, lng) = _people[n % _people.length];
    final shop = _stores[0];
    final menu = _itemsOf(shop);
    final lines = [
      for (var i = 0; i < 1 + n % 3; i++) _line({'product_id': menu[(n + i * 2) % menu.length]['id'], 'quantity': 1 + (n + i) % 2, 'option_ids': const [], 'note': i == 0 && n == 0 ? 'بدون بصل رجاءً' : null}),
    ];
    final subtotal = lines.fold<int>(0, (s, l) => s + (l['unit_price'] as int) * (l['quantity'] as int));
    final at = now().subtract(Duration(minutes: ago));
    _board.insert(0, {
      'uuid': 'board-$n', 'number': 'WM-${201 + n}', 'kind': 'store', 'state': state, 'pickup': n == 2, 'store': {for (final k in ['id', 'name', 'art', 'color', 'phone', 'lat', 'lng', 'address']) k: shop[k]},
      'lines': lines, 'subtotal': subtotal, 'delivery_fee': n == 2 ? 0 : 1500, 'total': subtotal + (n == 2 ? 0 : 1500), 'address': n == 2 ? null : address, 'lat': lat, 'lng': lng,
      'note': null, 'placed_at': at.toUtc().toIso8601String(), 'times': <String, dynamic>{if (state != 'new') 'accepted': at.toUtc().toIso8601String()}, 'can_cancel': state == 'new', 'customer': {'name': name, 'phone': phone},
    });
  }

  late final _seller = DemoSeller(now);

  Object _partner(String method, List<String> p, Json b) {
    if (p case ['auth', final way]) {
      if (way == 'activate') _role = 'seller';
      return {'token': 'demo'};
    }
    if (_role == 'seller') {
      switch (p) {
        case ['stores', _, 'products', final id, 'availability']:
          return {'id': int.parse(id), 'available': _seller.available(id, b['available'] == true)};
        case ['stores', _, 'pause']:
          break;
        case ['stores', _, ...final way]:
          return _seller.answer(method, way, b) ?? (throw const _No('ما موجود', 404));
      }
      return {'stores': [_seller.listed], 'orders': <Json>[], 'stats': {'orders': 0, 'delivered': 0, 'sales': 0}};
    }
    if (_nextOrder != null && now().isAfter(_nextOrder!) && _board.where((o) => o['state'] == 'new').length < 3) {
      _newOrder();
      _nextOrder = now().add(const Duration(seconds: 50));
    }
    switch (p) {
      case ['orders', final uuid, final action]:
        final o = _board.firstWhere((o) => o['uuid'] == uuid);
        o['state'] = {'accept': 'accepted', 'ready': 'ready', 'cancel': 'cancelled', 'delivered': 'delivered'}[action];
        (o['times'] as Json)['${o['state']}'] = now().toUtc().toIso8601String();
        if (action == 'accept') o['arrives_at'] = now().add(Duration(minutes: (b['minutes'] as int?) ?? 20)).toUtc().toIso8601String();
        if (action == 'cancel') o['cancel_reason'] = b['reason'];
      case ['stores', final id, 'pause']:
        final m = b['minutes'] as int, until = now().add(Duration(minutes: m));
        _store(id)
          ..['paused'] = m > 0
          ..['open'] = m == 0
          ..['opens_at'] = m > 0 ? '${until.hour.toString().padLeft(2, '0')}:${until.minute.toString().padLeft(2, '0')}' : null;
      case ['stores', final id, 'menu']:
        return {'sections': _menus[int.parse(id)]};
      case ['stores', _, 'products', final id, 'availability']:
        _items[int.parse(id)]!['available'] = b['available'];
        return {'id': int.parse(id), 'available': b['available']};
    }
    final done = _board.where((o) => o['state'] == 'delivered');
    return {
      'stores': [_stores[0]],
      'orders': _board,
      'stats': {'orders': _board.where((o) => o['state'] != 'cancelled').length, 'delivered': done.length, 'sales': done.fold<int>(0, (s, o) => s + (o['subtotal'] as int))},
    };
  }

  Object _driver(List<String> p, Json b) {
    switch (p) {
      case ['online']:
        _online = b['online'] == true;
      case ['location']:
        return {'ok': true};
      case ['pool', final uuid, 'take']:
        final o = _pool.firstWhere((r) => r['uuid'] == uuid, orElse: () => throw const _No('أخذه سايق ثاني قبلك.', 409));
        _runs.insert(0, {...o, 'to_collect': o['total'], 'out_at': now().toUtc().toIso8601String(), 'delivered_at': null});
      case ['runs', final uuid, 'delivered']:
        _runs.firstWhere((r) => r['uuid'] == uuid)['delivered_at'] = now().toUtc().toIso8601String();
    }
    final done = _runs.where((r) => r['delivered_at'] != null);
    return {
      'driver': {'id': 1, 'name': 'علي السايق', 'phone': '07701112233', 'is_online': _online},
      'runs': _runs,
      'pool': _online ? [for (final r in _pool) {...r, 'customer_name': null, 'customer_phone': null}] : [],
      'stats': {'delivered': done.length, 'cash': done.fold<int>(0, (s, r) => s + (r['to_collect'] as int)), 'fees': done.fold<int>(0, (s, r) => s + (r['fee'] as int))},
    };
  }

  /// Ready orders nobody has taken, from three places and one errand.
  List<Json> get _pool => [
        for (var i = 0; i < 4; i++)
          if (!_runs.any((r) => r['uuid'] == 'pool-$i'))
            () {
              final (name, phone, address, lat, lng) = _people[i];
              final s = _stores[i];
              final errand = i == 3;
              final item = _itemsOf(s).first;
              final fee = errand ? 3500 : 1000 + i * 500;
              return <String, dynamic>{
                'uuid': 'pool-$i', 'number': 'WM-${301 + i}', 'state': 'ready', 'customer_name': name, 'customer_phone': phone, 'address': address, 'lat': lat, 'lng': lng, 'fee': fee,
                'total': errand ? fee : (item['price'] as int) + fee, 'prepaid': false, 'note': i == 0 ? 'دك الجرس مرتين' : null,
                'pickup': errand ? {'name': null, 'phone': '07709998877', 'address': 'السوق الكبير، محل الأمل', 'lat': 35.4688, 'lng': 44.3905} : {for (final k in ['name', 'phone', 'address', 'lat', 'lng']) k: s[k]},
                'errand': errand ? {'type': 'deliver', 'what': 'كيس ملابس'} : null,
                'lines': errand ? [] : [{'name': item['name'], 'quantity': 1}],
              };
            }(),
      ];
}

class _No implements Exception {
  const _No(this.message, this.status, [this.reason = '']);
  final String message, reason;
  final int status;
}
