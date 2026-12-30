/// How many of an amount's digits are fractions: none for the dinar. The server says (config.decimals).
int moneyDecimals = 0;

/// "8,500 د.ع" from minor units.
String money(int minor, {bool unit = true}) {
  final decimals = moneyDecimals;
  final negative = minor < 0;
  var digits = minor.abs().toString().padLeft(decimals + 1, '0');
  var fraction = '';
  if (decimals > 0) {
    fraction = '.${digits.substring(digits.length - decimals)}';
    digits = digits.substring(0, digits.length - decimals);
  }
  final out = StringBuffer();
  for (var i = 0; i < digits.length; i++) {
    if (i > 0 && (digits.length - i) % 3 == 0) out.write(',');
    out.write(digits[i]);
  }
  return '${negative ? '-' : ''}$out$fraction${unit ? ' د.ع' : ''}';
}

String two(int n) => n.toString().padLeft(2, '0');

/// "7:05 م"
String clock(DateTime time) {
  final t = time.toLocal();
  final h = t.hour % 12 == 0 ? 12 : t.hour % 12;
  return '$h:${two(t.minute)} ${t.hour < 12 ? 'ص' : 'م'}';
}

/// "18:30" from the server, as people say it: "6:30 م".
String clockOf(String hhmm) {
  final parts = hhmm.split(':').map(int.parse).toList();
  return clock(DateTime(2000, 1, 1, parts[0], parts[1]));
}

const weekdays = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

String day(DateTime time, {DateTime? now}) {
  final t = time.toLocal();
  final n = (now ?? DateTime.now()).toLocal();
  final days = DateTime.utc(n.year, n.month, n.day).difference(DateTime.utc(t.year, t.month, t.day)).inDays;
  if (days == 0) return 'اليوم';
  if (days == 1) return 'البارحة';
  if (days == -1) return 'باچر';
  if (days > -7 && days < 7) return weekdays[t.weekday % 7];
  return '${t.year}/${t.month}/${t.day}';
}

/// "3 أصناف": Arabic counts one, two, a few and many differently.
String count(int n, String one, String two, String few, String many) => switch (n) {
      1 => one,
      2 => two,
      >= 3 && <= 10 => '$n $few',
      _ => '$n $many',
    };

String itemsCount(int n) => count(n, 'صنف واحد', 'صنفين', 'أصناف', 'صنف');
String minutesCount(int n) => count(n, 'دقيقة', 'دقيقتين', 'دقايق', 'دقيقة');

/// 2026-05-07 → 7/5/2026, kept in its order inside Arabic text.
String dateOf(String ymd) => '\u2066${ymd.split('-').reversed.map((p) => p.length > 2 ? p : '${int.parse(p)}').join('/')}\u2069';

/// ٠٧٧ or 077: both are typed. Letters and spaces go.
String latinDigits(String s) => String.fromCharCodes([
      for (final u in s.runes)
        if (u >= 0x660 && u <= 0x669) u - 0x660 + 48 else if (u >= 0x6F0 && u <= 0x6F9) u - 0x6F0 + 48 else u,
    ]).replaceAll(RegExp(r'[^0-9+]'), '');
