/// Money is kept as integers in the currency's minor units, as on the server.
String formatMoney(int amount, {int decimals = 0, String currency = 'IQD'}) {
  final negative = amount < 0;
  var digits = amount.abs().toString();
  var fraction = '';
  if (decimals > 0) {
    digits = digits.padLeft(decimals + 1, '0');
    fraction = '.${digits.substring(digits.length - decimals)}';
    digits = digits.substring(0, digits.length - decimals);
  }
  final grouped = StringBuffer();
  for (var i = 0; i < digits.length; i++) {
    if (i > 0 && (digits.length - i) % 3 == 0) grouped.write(',');
    grouped.write(digits[i]);
  }
  final symbol = currency == 'IQD' ? 'د.ع' : currency;
  return '${negative ? '-' : ''}$grouped$fraction $symbol';
}

/// A decimal quantity string ("1", "2.5") without trailing zeros.
String formatQty(double q) {
  if (q == q.roundToDouble()) return q.toInt().toString();
  return q.toStringAsFixed(3).replaceFirst(RegExp(r'0+$'), '');
}
