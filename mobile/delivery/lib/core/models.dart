import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';

import 'api.dart';
import 'format.dart';

double? _double(Object? v) => v == null ? null : (v is num ? v.toDouble() : double.tryParse('$v'));
int _int(Object? v) => v is num ? v.round() : int.tryParse('$v') ?? 0;
DateTime? _time(Object? v) => v == null ? null : DateTime.tryParse('$v');
List<Json> _list(Object? v) => [for (final e in (v as List? ?? const [])) e as Json];
LatLng? place(Object? lat, Object? lng) {
  final a = _double(lat), b = _double(lng);
  return a == null || b == null ? null : LatLng(a, b);
}

Color hex(String? value, Color fallback) {
  final v = value == null ? null : int.tryParse(value.replaceFirst('#', ''), radix: 16);
  return v == null ? fallback : Color(0xFF000000 | v);
}

const storeKinds = {
  'restaurant': ('مطاعم', 'plate'),
  'market': ('سوبرماركت', 'basket'),
  'sweets': ('حلويات', 'cake'),
  'cafe': ('كافيهات', 'coffee'),
  'pharmacy': ('صيدليات', 'medicine'),
  'shop': ('محلات', 'bags'),
};

class Store {
  Store(this.json)
      : id = _int(json['id']),
        name = '${json['name']}',
        kind = '${json['kind'] ?? 'restaurant'}',
        tags = [for (final t in (json['tags'] as List? ?? const [])) '$t'],
        description = json['description'] as String?,
        logo = json['logo'] as String?,
        cover = json['cover'] as String?,
        art = '${json['art'] ?? storeKinds[json['kind']]?.$2 ?? 'store'}',
        color = hex(json['color'] as String?, const Color(0xFF2340D9)),
        phone = json['phone'] as String?,
        address = json['address'] as String?,
        at = place(json['lat'], json['lng']),
        open = json['open'] == true,
        paused = json['paused'] == true,
        partner = json['partner'] == true,
        active = json['active'] != false,
        openRequested = json['open_requested'] == true,
        pending = _int((json['review'] as Map?)?['pending']),
        rejected = _int((json['review'] as Map?)?['rejected']),
        opensAt = json['opens_at'] as String?,
        hours = json['hours'] as List?,
        featured = json['featured'] == true,
        minOrder = _int(json['min_order']),
        fee = _int(json['fee']),
        freeOver = json['free_over'] == null ? null : _int(json['free_over']),
        offer = json['offer'] is Map ? (percent: _int((json['offer'] as Map)['percent']), min: _int((json['offer'] as Map)['min']), max: _int((json['offer'] as Map)['max'])) : null,
        eta = (_int((json['eta'] as List?)?.first), _int((json['eta'] as List?)?.last)),
        rating = _double(json['rating']),
        ratingCount = _int(json['rating_count']),
        distanceKm = _double(json['distance_km']),
        reaches = json['reaches'] != false;

  final Json json;
  final int id, minOrder, fee, ratingCount;

  /// For the partners' app: a seller of their own menu, and what of it waits for the management.
  final bool partner, active, openRequested;
  final int pending, rejected;
  final String name, kind, art;
  final List<String> tags;
  final String? description, logo, cover, phone, address, opensAt;
  final Color color;
  final LatLng? at;
  final bool open, paused, featured, reaches;
  final List? hours;
  final int? freeOver;

  /// Its own offer on the food, without a code.
  final ({int percent, int min, int max})? offer;
  final (int, int) eta;
  final double? rating, distanceKm;

  /// Within its hours at a time on this phone's clock?
  bool opens(DateTime t) {
    if (hours == null) return true;
    final time = '${two(t.hour)}:${two(t.minute)}';
    final today = hours![t.weekday % 7] as List?, before = hours![(t.weekday + 6) % 7] as List?;
    if (today != null) {
      final a = '${today[0]}', z = '${today[1]}';
      if (time.compareTo(a) >= 0 && (a.compareTo(z) > 0 || time.compareTo(z) < 0)) return true;
    }
    return before != null && '${before[0]}'.compareTo('${before[1]}') > 0 && time.compareTo('${before[1]}') < 0;
  }
}

class OptionGroup {
  OptionGroup(Json j)
      : id = _int(j['id']),
        name = '${j['name']}',
        min = _int(j['min']),
        max = _int(j['max']),
        options = [for (final o in _list(j['options'])) (id: _int(o['id']), name: '${o['name']}', price: _int(o['price']))];
  final int id, min, max;
  final String name;
  final List<({int id, String name, int price})> options;
}

class Variant {
  Variant(Json j)
      : id = _int(j['id']),
        name = '${j['name']}',
        price = _int(j['price']),
        available = j['available'] != false,
        groups = [for (final g in _list(j['groups'])) OptionGroup(g)];
  final int id, price;
  final String name;
  final bool available;
  final List<OptionGroup> groups;
}

class Item {
  Item(Json j)
      : id = _int(j['id']),
        name = '${j['name']}',
        description = j['description'] as String?,
        price = _int(j['price']),
        image = j['image'] as String?,
        art = '${j['art'] ?? 'plate'}',
        popular = j['popular'] == true,
        available = j['available'] != false,
        variants = [for (final v in _list(j['variants'])) Variant(v)],
        groups = [for (final g in _list(j['groups'])) OptionGroup(g)],
        storeId = _int(j['store_id']),
        storeName = '${j['store_name'] ?? ''}',
        storeOpen = j['store_open'] != false;
  final int id, price, storeId;
  final String name, art, storeName;
  final String? description, image;
  final bool popular, available, storeOpen;
  final List<Variant> variants;
  final List<OptionGroup> groups;

  /// Sizes or extras to pick: the + opens the dish instead of adding it.
  bool get hasChoices => variants.isNotEmpty || groups.isNotEmpty;
}

class MenuSection {
  MenuSection(Json j) : id = _int(j['id']), name = '${j['name']}'.split(' · ').first, items = [for (final i in _list(j['items'])) Item(i)];
  final int id;
  final String name;
  final List<Item> items;
}

class PromoBanner {
  PromoBanner(Json j)
      : title = '${j['title']}',
        subtitle = j['subtitle'] as String?,
        image = j['image'] as String?,
        art = j['art'] as String?,
        color = hex(j['color'] as String?, const Color(0xFF2340D9)),
        storeId = j['store_id'] == null ? null : _int(j['store_id']);
  final String title;
  final String? subtitle, image, art;
  final Color color;
  final int? storeId;
}

class Address {
  Address(Json j)
      : id = _int(j['id']),
        label = '${j['label']}',
        area = j['area'] as String?,
        details = '${j['details']}',
        full = '${j['full'] ?? j['details']}',
        at = place(j['lat'], j['lng']),
        isDefault = j['is_default'] == true;
  final int id;
  final String label, details, full;
  final String? area;
  final LatLng? at;
  final bool isDefault;

  /// "البيت 2" is still a home.
  static String plain(String label) => label.replaceFirst(RegExp(r' \d+$'), '');

  String get art => switch (plain(label)) { 'البيت' => 'house', 'الشغل' => 'office', _ => 'pin' };
}

class CartLine {
  CartLine({required this.productId, required this.itemId, required this.name, required this.art, this.image, required this.price, required this.quantity, this.optionIds = const [], this.choices = '', this.note = ''});
  factory CartLine.fromJson(Json j) => CartLine(
        productId: _int(j['p']),
        itemId: _int(j['i']),
        name: '${j['n']}',
        art: '${j['a']}',
        image: j['m'] as String?,
        price: _int(j['u']),
        quantity: _int(j['q']),
        optionIds: [for (final o in j['o'] as List) _int(o)],
        choices: '${j['c']}',
        note: '${j['t']}',
      );
  final int productId, itemId, price;
  final String name, art, choices, note;
  final String? image;
  final List<int> optionIds;
  int quantity;

  int get total => price * quantity;
  bool sameAs(CartLine o) => productId == o.productId && note == o.note && optionIds.length == o.optionIds.length && optionIds.toSet().containsAll(o.optionIds);
  Json toJson() => {'p': productId, 'i': itemId, 'n': name, 'a': art, 'm': image, 'u': price, 'q': quantity, 'o': optionIds, 'c': choices, 't': note};
  Json toRequest() => {'product_id': productId, 'quantity': quantity, 'option_ids': optionIds, 'note': note.isEmpty ? null : note};
}

class Quote {
  Quote(Json j)
      : subtotal = _int(j['subtotal']),
        fee = _int(j['delivery_fee']),
        fullFee = _int(j['full_fee']),
        total = _int(j['total']),
        discount = _int(j['discount']),
        discountLabel = j['discount_label'] as String?,
        freeOver = j['free_over'] == null ? null : _int(j['free_over']),
        couponTitle = (j['coupon'] as Json?)?['title'] as String?,
        couponError = j['coupon_error'] as String?,
        problem = (j['problem'] as Json?)?['message'] as String?,
        problemReason = (j['problem'] as Json?)?['reason'] as String?;
  final int subtotal, fee, fullFee, total, discount;
  final int? freeOver;
  final String? discountLabel, couponTitle, couponError, problem, problemReason;
}

class OrderLine {
  OrderLine(Json j)
      : productId = _int(j['product_id']),
        name = '${j['name']}',
        quantity = _int(j['quantity']),
        unitPrice = _int(j['unit_price']),
        note = j['note'] as String?,
        options = [for (final o in _list(j['options'])) (id: _int(o['id']), name: '${o['name']}')];
  final int productId, quantity, unitPrice;
  final String name;
  final String? note;
  final List<({int id, String name})> options;
}

/// Where an order is. The customer, the restaurant and the driver read the same states.
enum Stage { placed, cooking, ready, out, delivered, cancelled }

class Order {
  Order(this.json)
      : uuid = '${json['uuid']}',
        number = '${json['number']}',
        errand = json['kind'] == 'errand',
        stage = switch (json['state']) { 'accepted' => Stage.cooking, 'ready' => Stage.ready, 'out' => Stage.out, 'delivered' => Stage.delivered, 'cancelled' => Stage.cancelled, _ => Stage.placed },
        pickup = json['pickup'] == true,
        storeId = (json['store'] as Json?)?['id'] as int?,
        storeName = '${(json['store'] as Json?)?['name'] ?? 'فزعة'}',
        storeArt = '${(json['store'] as Json?)?['art'] ?? 'package'}',
        storeLogo = (json['store'] as Json?)?['logo'] as String?,
        storeColor = hex((json['store'] as Json?)?['color'] as String?, const Color(0xFF2F6F5E)),
        storePhone = (json['store'] as Json?)?['phone'] as String?,
        storeAt = json['kind'] == 'errand'
            ? place(((json['errand'] as Json?)?['pickup'] as Json?)?['lat'], ((json['errand'] as Json?)?['pickup'] as Json?)?['lng'])
            : place((json['store'] as Json?)?['lat'], (json['store'] as Json?)?['lng']),
        lines = [for (final l in _list(json['lines'])) OrderLine(l)],
        subtotal = _int(json['subtotal']),
        discount = _int(json['discount']),
        problem = json['problem'] as Json?,
        fee = _int(json['delivery_fee']),
        total = _int(json['total']),
        address = json['address'] as String?,
        at = place(json['lat'], json['lng']),
        note = json['note'] as String?,
        errandWhat = (json['errand'] as Json?)?['what'] as String?,
        errandFrom = ((json['errand'] as Json?)?['pickup'] as Json?)?['address'] as String?,
        placedAt = _time(json['placed_at']) ?? DateTime.now(),
        dueAt = _time(json['due_at']),
        arrivesAt = _time(json['arrives_at']),
        times = {for (final e in ((json['times'] as Map?) ?? const {}).entries) '${e.key}': ?_time(e.value)},
        canCancel = json['can_cancel'] == true,
        cancelReason = json['cancel_reason'] as String?,
        stars = json['stars'] as int?,
        driverName = (json['driver'] as Json?)?['name'] as String?,
        driverPhone = (json['driver'] as Json?)?['phone'] as String?,
        driverAt = place((json['driver'] as Json?)?['lat'], (json['driver'] as Json?)?['lng']),
        customerName = (json['customer'] as Json?)?['name'] as String?,
        customerPhone = (json['customer'] as Json?)?['phone'] as String?;

  final Json json;
  final String uuid, number, storeName, storeArt;
  final bool errand, pickup, canCancel;
  final Stage stage;
  final int? storeId, stars;
  final String? storeLogo, storePhone, address, note, errandWhat, errandFrom, cancelReason, driverName, driverPhone, customerName, customerPhone;
  final Color storeColor;
  final LatLng? storeAt, at, driverAt;
  final List<OrderLine> lines;
  final int subtotal, discount, fee, total;

  /// What the customer said is wrong with it, and the answer.
  final Json? problem;
  final DateTime placedAt;
  final DateTime? dueAt, arrivesAt;
  final Map<String, DateTime> times;

  bool get active => stage != Stage.delivered && stage != Stage.cancelled;
  int get pieces => lines.fold(0, (s, l) => s + l.quantity);

  String get title => switch (stage) {
        Stage.placed => 'وصلنا طلبك',
        Stage.cooking => 'دا يتجهز طلبك',
        Stage.ready => pickup ? 'طلبك جاهز للاستلام' : errand ? 'ندورلك على سايق' : 'طلبك جاهز وينتظر السايق',
        Stage.out => 'السايق بالطريق إلك',
        Stage.delivered => pickup ? 'استلمت طلبك' : 'وصل الطلب، بالعافية',
        Stage.cancelled => 'انلغى الطلب',
      };

  String get short => switch (stage) {
        Stage.placed => 'بانتظار المطعم',
        Stage.cooking => 'قيد التجهيز',
        Stage.ready => pickup ? 'جاهز' : errand ? 'ندور سايق' : 'ينتظر السايق',
        Stage.out => 'بالطريق',
        Stage.delivered => 'تم التوصيل',
        Stage.cancelled => 'ملغي',
      };
}

/// A trip as the driver sees it.
class Run {
  Run(this.json)
      : uuid = '${json['uuid']}',
        number = '${json['number']}',
        customerName = json['customer_name'] as String?,
        customerPhone = json['customer_phone'] as String?,
        address = json['address'] as String?,
        note = json['note'] as String?,
        at = place(json['lat'], json['lng']),
        fee = _int(json['fee']),
        total = _int(json['total']),
        toCollect = _int(json['to_collect']),
        prepaid = json['prepaid'] == true,
        pickupName = (json['pickup'] as Json?)?['name'] as String?,
        pickupPhone = (json['pickup'] as Json?)?['phone'] as String?,
        pickupAddress = (json['pickup'] as Json?)?['address'] as String?,
        pickupAt = place((json['pickup'] as Json?)?['lat'], (json['pickup'] as Json?)?['lng']),
        errandWhat = (json['errand'] as Json?)?['what'] as String?,
        errandBuy = (json['errand'] as Json?)?['type'] == 'buy',
        deliveredAt = _time(json['delivered_at']),
        lines = [for (final l in _list(json['lines'])) if (l['fee'] != true) (name: '${l['name']}', quantity: _double(l['quantity'])?.round() ?? 1)];
  final Json json;
  final String uuid, number;
  final String? customerName, customerPhone, address, note, pickupName, pickupPhone, pickupAddress, errandWhat;
  final LatLng? at, pickupAt;
  final int fee, total, toCollect;
  final bool prepaid, errandBuy;
  final DateTime? deliveredAt;
  final List<({String name, int quantity})> lines;
}
