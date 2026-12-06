import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:nuqta_waiter/api.dart';
import 'package:nuqta_waiter/models.dart';
import 'package:nuqta_waiter/money.dart';
import 'package:nuqta_waiter/strings.dart';

void main() {
  final kebab = Product(id: 1, name: 'Kebab', price: 9000);
  final sauce = Option(7, 'Spicy', 500);

  test('money is formatted from minor units', () {
    expect(formatMoney(18000), '18,000 د.ع');
    expect(formatMoney(123456, decimals: 2, currency: 'USD'), '1,234.56 USD');
    expect(formatMoney(5, decimals: 2, currency: 'USD'), '0.05 USD');
    expect(formatQty(2), '2');
    expect(formatQty(1.25), '1.25');
  });

  test('adding the same dish joins its line; other options start a new one', () {
    final t = Ticket(uuid: newUuid(), configId: 1, tableId: 3);
    t.add(kebab, []);
    t.add(kebab, []);
    t.add(kebab, [sauce]);
    expect(t.lines.length, 2);
    expect(t.lines.first.quantity, 2);
    expect(t.lines.last.unitPrice, 9500);
    expect(t.estimate, 27500);
    expect(t.unsentCount, 3);
    expect(t.dirty, isTrue);
  });

  test('a sent quantity cannot be taken back from the phone', () {
    final t = Ticket.fromJson({
      'uuid': 'u', 'config_id': 1, 'table_id': 3, 'version': 2, 'total': 18000,
      'lines': [
        {'key': 'k', 'product_id': 1, 'name': 'Kebab', 'quantity': '2', 'unit_price': 9000, 'sent': '2', 'options': []}
      ],
    });
    expect(t.dirty, isFalse);
    expect(t.setQuantity(t.lines.first, 1), isFalse);
    expect(t.setQuantity(t.lines.first, 3), isTrue);
    expect(t.unsentCount, 1);
    final body = t.payload(send: true);
    expect(body['version'], 2);
    expect(body.containsKey('total'), isFalse);
    expect(body['lines'][0]['quantity'], '3');
  });

  test('option groups behave like the web screens', () {
    final one = OptionGroup(1, 'Size', 1, 1, [Option(1, 'S', 0), Option(2, 'L', 1000)]);
    var picked = one.toggle({}, one.options[0]);
    picked = one.toggle(picked, one.options[1]);
    expect(picked, {2});
    expect(one.satisfiedBy({}), isFalse);
    final two = OptionGroup(2, 'Extras', 0, 2, [Option(3, 'a', 0), Option(4, 'b', 0), Option(5, 'c', 0)]);
    picked = two.toggle(two.toggle(two.toggle({}, two.options[0]), two.options[1]), two.options[2]);
    expect(picked, {3, 4});
  });

  test('uuids are version 4', () {
    expect(RegExp(r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$').hasMatch(newUuid()), isTrue);
  });

  test('server addresses are normalised', () {
    expect(Api.normalise('pos.example.com/'), 'https://pos.example.com');
    expect(Api.normalise('pos.lan'), 'http://pos.lan');
    expect(Api.normalise('192.168.1.10:8000'), 'http://192.168.1.10:8000');
    expect(Api.normalise('http://x.test'), 'http://x.test');
  });

  test('every language has every text', () {
    expect(missingKeys('ar'), isEmpty);
    expect(missingKeys('ckb'), isEmpty);
  });

  test('the api signs in, reads the waiter data and saves with the token', () async {
    final seen = <String>[];
    final client = MockClient((req) async {
      seen.add('${req.method} ${req.url.path} ${req.headers['Authorization'] ?? ''}');
      return switch (req.url.path) {
        '/api/v1/auth/token' => http.Response(jsonEncode({'token': '1|abc', 'user': {'name': 'Ali'}}), 201),
        '/api/v1/pos/restaurant/waiter' => http.Response(
            jsonEncode({
              'registers': [{'id': 1, 'name': 'Hall'}],
              'configId': 1,
              'catalog': {'products': [{'id': 1, 'name': 'Kebab', 'price': 9000, 'category_id': 2}], 'categories': [{'id': 2, 'name': 'Grill'}]},
              'floors': [{'id': 1, 'name': 'Main', 'tables': [{'id': 3, 'floor_id': 1, 'name': 'T1', 'seats': 4}]}],
              'options': {'groups': [{'id': 5, 'name': 'Sauce', 'min': 0, 'max': 1, 'options': [{'id': 7, 'name': 'Spicy', 'price': 500}]}], 'products': {'1': [5]}},
              'waiter': {'id': 9, 'name': 'Ali'},
              'currency': 'IQD',
              'decimals': 0,
            }),
            200,
            headers: {'content-type': 'application/json; charset=utf-8'}),
        _ when req.method == 'PUT' => http.Response(jsonEncode({'ticket': {...jsonDecode(req.body), 'uuid': 'u', 'total': 9000, 'version': 1}}), 200),
        _ => http.Response('{}', 404),
      };
    });
    final api = Api('pos.example.com', client: client);
    await api.login('a@b.c', 'secret', 'phone');
    final data = await api.waiter();
    expect(data.floors.first.tables.first.name, 'T1');
    expect(data.groupsFor(1).first.name, 'Sauce');
    final t = Ticket(uuid: 'u', configId: 1, tableId: 3)..add(data.products.first, []);
    final saved = await api.save(t, send: true);
    expect(saved.total, 9000);
    expect(saved.version, 1);
    expect(seen.last, 'PUT /api/v1/pos/restaurant/tickets/u Bearer 1|abc');
  });

  test('a conflict comes back with the server copy', () async {
    final api = Api('pos.example.com', token: 't', client: MockClient((req) async => http.Response(jsonEncode({'reason': 'conflict', 'message': 'x', 'ticket': {'uuid': 'u', 'version': 5}}), 409)));
    try {
      await api.save(Ticket(uuid: 'u', configId: 1), send: false);
      fail('should throw');
    } on ApiError catch (e) {
      expect(e.reason, 'conflict');
      expect(e.body?['ticket']['version'], 5);
    }
  });

  test('texts switch with the language', () {
    appLanguage.value = 'ckb';
    expect(tr('send'), 'ناردن بۆ چێشتخانە');
    appLanguage.value = 'ar';
    expect(tr('min_choices', {'n': 2}), 'اختر 2 على الأقل');
  });
}
