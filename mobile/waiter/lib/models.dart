import 'dart:convert';
import 'dart:math';

/// A random UUID v4, for new bills and their lines (the server keys on them).
String newUuid([Random? random]) {
  final r = random ?? Random.secure();
  final b = List<int>.generate(16, (_) => r.nextInt(256));
  b[6] = (b[6] & 0x0f) | 0x40;
  b[8] = (b[8] & 0x3f) | 0x80;
  final h = b.map((x) => x.toRadixString(16).padLeft(2, '0')).join();
  return '${h.substring(0, 8)}-${h.substring(8, 12)}-${h.substring(12, 16)}-${h.substring(16, 20)}-${h.substring(20)}';
}

double _num(Object? v) => v is num ? v.toDouble() : double.tryParse('${v ?? 0}') ?? 0;
int _int(Object? v) => v is num ? v.toInt() : int.tryParse('${v ?? 0}') ?? 0;

class Product {
  Product({required this.id, required this.name, required this.price, this.categoryId, this.available = true, this.color});

  factory Product.fromJson(Map<String, dynamic> j) => Product(
        id: _int(j['id']),
        name: '${j['name']}',
        price: _int(j['price']),
        categoryId: j['category_id'] == null ? null : _int(j['category_id']),
        available: j['available'] != false,
        color: j['color'] as String?,
      );

  final int id;
  final String name;
  final int price;
  final int? categoryId;
  final bool available;
  final String? color;
}

class Category {
  Category(this.id, this.name);
  factory Category.fromJson(Map<String, dynamic> j) => Category(_int(j['id']), '${j['name']}');
  final int id;
  final String name;
}

class Option {
  Option(this.id, this.name, this.price);
  factory Option.fromJson(Map<String, dynamic> j) => Option(_int(j['id']), '${j['name']}', _int(j['price']));
  final int id;
  final String name;
  final int price;
  Map<String, dynamic> toJson() => {'id': id, 'name': name, 'price': price};
}

class OptionGroup {
  OptionGroup(this.id, this.name, this.min, this.max, this.options);
  factory OptionGroup.fromJson(Map<String, dynamic> j) => OptionGroup(
      _int(j['id']), '${j['name']}', _int(j['min']), _int(j['max']), [for (final o in (j['options'] as List? ?? [])) Option.fromJson(o)]);
  final int id;
  final String name;
  final int min;

  /// 0 = no limit, 1 = pick one (radio buttons).
  final int max;
  final List<Option> options;

  /// Tapping an option, the same way as the web screens (modules/Restaurant/resources/js/options.js).
  Set<int> toggle(Set<int> picked, Option option) {
    final next = {...picked};
    if (next.remove(option.id)) return next;
    final mine = options.map((o) => o.id).toSet();
    if (max == 1) next.removeAll(mine);
    if (max > 1 && next.where(mine.contains).length >= max) return next;
    next.add(option.id);
    return next;
  }

  bool satisfiedBy(Set<int> picked) {
    final n = options.where((o) => picked.contains(o.id)).length;
    return n >= min && (max == 0 || n <= max);
  }
}

class DiningTable {
  DiningTable(this.id, this.floorId, this.name, this.seats, {this.shape = 'square', this.x = 0, this.y = 0, this.w = 2, this.h = 2});
  factory DiningTable.fromJson(Map<String, dynamic> j) => DiningTable(_int(j['id']), _int(j['floor_id']), '${j['name']}', _int(j['seats']),
      shape: '${j['shape'] ?? 'square'}', x: _int(j['x']), y: _int(j['y']), w: j['w'] == null ? 2 : _int(j['w']), h: j['h'] == null ? 2 : _int(j['h']));
  final int id;
  final int floorId;
  final String name;
  final int seats;

  /// square or round, and the place on the floor's grid (cells, from the top start corner).
  final String shape;
  final int x, y, w, h;
}

/// A point of interest on the floor (kitchen, cashier, entrance...), set in the dashboard.
class FloorMarker {
  FloorMarker(this.type, this.label, this.x, this.y, this.w, this.h);
  factory FloorMarker.fromJson(Map<String, dynamic> j) => FloorMarker('${j['type']}', j['label'] as String?, _int(j['x']), _int(j['y']),
      j['w'] == null ? 1 : _int(j['w']), j['h'] == null ? 1 : _int(j['h']));
  final String type;
  final String? label;
  final int x, y, w, h;
}

class Floor {
  Floor(this.id, this.name, this.tables, [this.markers = const []]);
  factory Floor.fromJson(Map<String, dynamic> j) => Floor(_int(j['id']), '${j['name']}', [for (final t in (j['tables'] as List? ?? [])) DiningTable.fromJson(t)],
      [for (final m in (j['markers'] as List? ?? [])) FloorMarker.fromJson(m)]);
  final int id;
  final String name;
  final List<DiningTable> tables;
  final List<FloorMarker> markers;
}

/// An open bill as the floor plan sees it (no lines).
class OpenBill {
  OpenBill.fromJson(Map<String, dynamic> j)
      : uuid = '${j['uuid']}',
        tableId = j['table_id'] == null ? null : _int(j['table_id']),
        name = '${j['name'] ?? ''}',
        total = _int(j['total']),
        guests = _int(j['guests']),
        unsent = j['unsent'] == true,
        ready = j['ready'] == true;
  final String uuid;
  final int? tableId;
  final String name;
  final int total;
  final int guests;
  final bool unsent;
  final bool ready;
}

class TicketLine {
  TicketLine({
    required this.key,
    required this.productId,
    required this.name,
    required this.quantity,
    required this.unitPrice,
    this.options = const [],
    this.note = '',
    this.sent = 0,
    this.discountPercent = '0',
    this.course = 1,
  });

  factory TicketLine.fromJson(Map<String, dynamic> j) => TicketLine(
        key: '${j['key']}',
        productId: _int(j['product_id']),
        name: '${j['name']}',
        quantity: _num(j['quantity']),
        unitPrice: _int(j['unit_price']),
        options: [for (final o in (j['options'] as List? ?? [])) Option.fromJson(o)],
        note: '${j['note'] ?? ''}',
        sent: _num(j['sent']),
        discountPercent: '${j['discount_percent'] ?? '0'}',
        course: j['course'] == null ? 1 : _int(j['course']),
      );

  final String key;
  final int productId;
  final String name;
  double quantity;
  final int unitPrice;
  final List<Option> options;
  String note;
  double sent;
  final String discountPercent;
  final int course;

  double get unsent => max(0, quantity - sent);
  int get amount => (unitPrice * quantity).round();

  Map<String, dynamic> toJson() => {
        'key': key,
        'product_id': productId,
        'name': name,
        'quantity': _qty(quantity),
        'unit_price': unitPrice,
        'options': [for (final o in options) o.toJson()],
        'note': note,
        'discount_percent': discountPercent,
        'course': course,
      };

  static String _qty(double q) => q == q.roundToDouble() ? q.toInt().toString() : q.toString();
}

/// A table's bill being edited on the phone.
class Ticket {
  Ticket({required this.uuid, required this.configId, this.tableId, this.name = '', this.guests = 0, List<TicketLine>? lines, this.version, this.total = 0})
      : lines = lines ?? [] {
    markSaved();
  }

  factory Ticket.fromJson(Map<String, dynamic> j) => Ticket(
        uuid: '${j['uuid']}',
        configId: _int(j['config_id']),
        tableId: j['table_id'] == null ? null : _int(j['table_id']),
        name: '${j['name'] ?? ''}',
        guests: _int(j['guests']),
        lines: [for (final l in (j['lines'] as List? ?? [])) TicketLine.fromJson(l)],
        version: j['version'] == null ? null : _int(j['version']),
        total: _int(j['total']),
      );

  final String uuid;
  final int configId;
  final int? tableId;
  final String name;
  int guests;
  final List<TicketLine> lines;
  int? version;

  /// The server's total (taxes included) after the last save.
  int total;
  String _saved = '';

  void markSaved() => _saved = _fingerprint();
  bool get dirty => _saved != _fingerprint();
  String _fingerprint() => jsonEncode([guests, for (final l in lines) l.toJson()]);

  double get unsentCount => lines.fold(0, (n, l) => n + l.unsent);

  /// Before taxes, for the screen while editing; the server's total replaces it after saving.
  int get estimate => lines.fold(0, (s, l) => s + l.amount);

  /// Adds one of a product, joining a line with the same options and no note.
  TicketLine add(Product p, List<Option> options, [String Function()? uuid]) {
    final key = (options.map((o) => o.id).toList()..sort()).join(',');
    for (final l in lines) {
      final lkey = (l.options.map((o) => o.id).toList()..sort()).join(',');
      if (l.productId == p.id && l.note.isEmpty && lkey == key) {
        l.quantity += 1;
        return l;
      }
    }
    final line = TicketLine(
      key: (uuid ?? newUuid)(),
      productId: p.id,
      name: p.name,
      quantity: 1,
      unitPrice: p.price + options.fold(0, (s, o) => s + o.price),
      options: options,
    );
    lines.add(line);
    return line;
  }

  /// Changes a quantity; false when it would take back what the kitchen already has.
  bool setQuantity(TicketLine line, double quantity) {
    if (quantity < line.sent) return false;
    if (quantity <= 0) {
      lines.remove(line);
    } else {
      line.quantity = quantity;
    }
    return true;
  }

  /// The body of PUT /api/v1/pos/restaurant/tickets/{uuid}. No total: the server prices the bill.
  Map<String, dynamic> payload({required bool send}) => {
        'config_id': configId,
        'table_id': tableId,
        'guests': guests,
        'version': version,
        'send': send,
        'lines': [for (final l in lines) l.toJson()],
      };
}

/// Everything the app needs from GET /api/v1/pos/restaurant/waiter.
class WaiterData {
  WaiterData.fromJson(Map<String, dynamic> j)
      : registers = [for (final r in (j['registers'] as List? ?? [])) (id: _int(r['id']), name: '${r['name']}')],
        configId = _int(j['configId']),
        products = [for (final p in (j['catalog']?['products'] as List? ?? [])) Product.fromJson(p)],
        categories = [for (final c in (j['catalog']?['categories'] as List? ?? [])) Category.fromJson(c)],
        floors = [for (final f in (j['floors'] as List? ?? [])) Floor.fromJson(f)],
        groups = {for (final g in (j['options']?['groups'] as List? ?? [])) _int(g['id']): OptionGroup.fromJson(g)},
        productGroups = {
          for (final e in ((j['options']?['products'] as Map?) ?? {}).entries) int.parse('${e.key}'): [for (final id in e.value as List) _int(id)]
        },
        waiterName = '${j['waiter']?['name'] ?? ''}',
        currency = '${j['currency'] ?? 'IQD'}',
        decimals = _int(j['decimals']),
        sound = j['sound'] is Map ? Map<String, dynamic>.from(j['sound'] as Map) : null;

  final List<({int id, String name})> registers;
  final int configId;
  final List<Product> products;
  final List<Category> categories;
  final List<Floor> floors;
  final Map<int, OptionGroup> groups;
  final Map<int, List<int>> productGroups;
  final String waiterName;
  final String currency;
  final int decimals;

  /// The shop's sound defaults (settings sound.*), or null from an older server.
  final Map<String, dynamic>? sound;

  List<OptionGroup> groupsFor(int productId) => [for (final id in productGroups[productId] ?? const <int>[]) if (groups[id] != null) groups[id]!];
}
