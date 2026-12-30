import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'home.dart';
import 'problem.dart';
import 'state.dart';
import 'tracking.dart';

typedef _Topic = ({String title, String art, List<(String, String)> asks});

/// Ready answers, on the phone itself so they open with no network, and the ways to reach a person.
class HelpPage extends StatefulWidget {
  const HelpPage({super.key});
  @override
  State<HelpPage> createState() => _HelpPageState();
}

class _HelpPageState extends State<HelpPage> {
  final _text = TextEditingController();

  static List<_Topic> _topics(Shop shop) => [
        (title: 'طلبي', art: 'receipt', asks: const [
          ('وين وصل طلبي؟', 'افتح "طلباتي" واضغط على الطلب. تشوف وين صار، ومن يطلع السايق تشوفه على الخريطة وتكدر تتصل بيه.'),
          ('شلون ألغي الطلب؟', 'افتح الطلب واضغط "ألغي الطلب". هذا يشتغل قبل ما يبدي المحل يحضره. إذا بدأ، اتصل بالمحل من صفحة الطلب.'),
          ('أريد أغير شي بالطلب', 'إذا المحل بعده ما بدأ، ألغي الطلب واطلبه من جديد. إذا بدأ، اتصل بالمحل من صفحة الطلب.'),
          ('أكدر أطلب لوقت ثاني؟', 'إي. بصفحة تأكيد الطلب اضغط على الوقت واختار اليوم والساعة، لليوم أو باچر.'),
        ]),
        (title: 'وصل ناقص أو غلط', art: 'problem', asks: const [
          ('ناقص شي أو وصل غلط، شسوي؟', 'افتح الطلب واضغط "عندي مشكلة"، اختار شنو صار وضيف صورة. توصل للإدارة مباشرة ونجاوبك بنفس الصفحة.'),
          ('شكد عندي وقت أبلغ؟', '14 يوم من وقت الطلب.'),
        ]),
        (title: 'الدفع والأسعار', art: 'money', asks: const [
          ('شلون أدفع؟', 'كاش للسايق من يوصل، أو بالمحل إذا تستلمه بنفسك.'),
          ('السعر اللي أشوفه يتغير بعدين؟', 'لا. المجموع اللي تأكد عليه هو اللي تدفعه، وبيه التوصيل. إذا تغير سعر قبل ما تأكد، نگولك أول.'),
          ('شلون ينحسب التوصيل؟', 'حسب المحل وبعد بيتك عنه، ويظهر لك بالسلة قبل ما تطلب.'),
        ]),
        (title: 'الخصومات والأكواد', art: 'ticket', asks: [
          const ('وين أكتب الكود؟', 'بالسلة، بخانة "عندك كود خصم؟". الأكواد الخاصة بيك تطلع جاهزة هناك بضغطة وحدة.'),
          const ('الكود ما اشتغل', 'شوف الكلام اللي يطلع جوه الخانة: يمكن انتهى، أو يحتاج طلب أكبر، أو لمحل ثاني، أو مستخدم قبل.'),
          const ('انلغى طلبي والكود راح؟', 'لا، الكود يرجعلك إذا انلغى الطلب.'),
          if (shop.services.contains('invite')) const ('شلون أدعو صديق؟', 'من حسابي، "ادعو أصدقاءك". صديقك يكتب رمزك من يسوي حساب وياخذ خصم، وانت تاخذ مثله من يوصل أول طلب إله.'),
        ]),
        (title: 'العناوين والحساب', art: 'pin', asks: const [
          ('شلون أغير عنواني؟', 'من حسابي، "عناويني". حدد المكان على الخريطة حتى السايق يوصلك بدون اتصال.'),
          ('نسيت كلمة السر', 'بصفحة الدخول اضغط "نسيت كلمة السر؟". وإذا ما وصلك رمز، اتصل بينا.'),
          ('شلون أحذف حسابي؟', 'من حسابي، "احذف حسابي". تنحذف عناوينك ومفضلتك وصور مشاكلك نهائياً.'),
        ]),
        if (shop.errands)
          (title: 'الفزعة', art: 'scooter', asks: const [
            ('شنو الفزعة؟', 'سايق ياخذ غرضك من مكان ويوصله لمكان ثاني، أو يشتريلك شي بالطريق. تشوف الأجرة قبل ما تطلب.'),
            ('شنو الممنوع؟', 'الفلوس والذهب والمواد الخطرة أو الممنوعة قانوناً.'),
          ]),
      ];

  static String _plain(String s) => s.replaceAll(RegExp('[أإآ]'), 'ا').replaceAll('ة', 'ه').replaceAll('ى', 'ي');

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final c = context.c;
    final q = _plain(_text.text.trim());
    final topics = [
      for (final t in _topics(shop))
        if ([for (final a in t.asks) if (q.isEmpty || _plain('${a.$1} ${a.$2}').contains(q)) a] case final asks when asks.isNotEmpty) (title: t.title, art: t.art, asks: asks),
    ];
    final Order? last = shop.orders?.where((o) => o.problem == null && DateTime.now().difference(o.placedAt).inDays < 7 && o.stage != Stage.cancelled).firstOrNull;
    final phone = shop.supportPhone;
    return Scaffold(
      appBar: AppBar(title: const Text('مركز المساعدة')),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 32), children: [
        TextField(controller: _text, onChanged: (_) => setState(() {}), decoration: InputDecoration(hintText: 'اكتب سؤالك، مثلاً: ألغي الطلب', prefixIcon: const Icon(Icons.search_rounded), suffixIcon: q.isEmpty ? null : IconButton(tooltip: 'مسح', icon: const Icon(Icons.close_rounded), onPressed: () => setState(_text.clear)))),
        if (last != null && q.isEmpty) ...[
          const Heading('طلبك الأخير', padding: EdgeInsets.fromLTRB(0, 22, 0, 10)),
          Panel(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Row(children: [
                SizedBox.square(dimension: 46, child: Photo(url: last.storeLogo, art: last.storeArt, color: last.storeColor, artSize: 34, radius: 14)),
                const SizedBox(width: 12),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(last.storeName, style: const TextStyle(fontWeight: FontWeight.w700)), Text('${last.short}، ${day(last.placedAt)}', style: TextStyle(color: c.muted, fontSize: 13))])),
              ]),
              const SizedBox(height: 12),
              Row(children: [
                Expanded(child: QuietButton('افتح الطلب', height: 44, onTap: () => go<void>(context, TrackingPage(order: last)))),
                const SizedBox(width: 10),
                Expanded(
                  child: QuietButton('عندي مشكلة', height: 44, icon: Icons.report_gmailerrorred_rounded, color: c.brand, onTap: () async {
                    final o = await go<Order>(context, ProblemPage(last));
                    if (o != null && context.mounted) go<void>(context, TrackingPage(order: o));
                  }),
                ),
              ]),
            ]),
          ),
        ],
        if (topics.isEmpty) const Padding(padding: EdgeInsets.only(top: 20), child: Blank(art: 'help', title: 'ما لكينا جواب', text: 'جرب كلمة ثانية، أو احچي ويانا.')),
        for (final (i, t) in topics.indexed) ...[
          Padding(
            padding: const EdgeInsets.fromLTRB(0, 24, 0, 10),
            child: Row(children: [Art(t.art, size: 28), const SizedBox(width: 9), Text(t.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700))]),
          ),
          Rise(
            index: i,
            child: Panel(
              padding: EdgeInsets.zero,
              child: Material(
                type: MaterialType.transparency,
                child: Column(children: [
                  for (final (k, a) in t.asks.indexed) ...[
                    if (k > 0) const Divider(indent: 16, endIndent: 16),
                    ExpansionTile(
                      key: ValueKey('${a.$1}$q'),
                      initiallyExpanded: q.isNotEmpty && topics.length < 3,
                      shape: const Border(),
                      collapsedShape: const Border(),
                      tilePadding: const EdgeInsets.symmetric(horizontal: 16),
                      childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                      expandedAlignment: AlignmentDirectional.centerStart,
                      iconColor: c.brand,
                      textColor: c.brand,
                      title: Text(a.$1, style: const TextStyle(fontWeight: FontWeight.w600)),
                      children: [Text(a.$2, style: TextStyle(color: c.muted, height: 1.65))],
                    ),
                  ],
                ]),
              ),
            ),
          ),
        ],
        if (phone != null) ...[
          const Heading('بعدك محتاج مساعدة؟', padding: EdgeInsets.fromLTRB(0, 28, 0, 10)),
          Row(children: [
            Expanded(child: QuietButton('اتصل بينا', icon: Icons.call_outlined, onTap: () => dial(context, phone))),
            const SizedBox(width: 10),
            Expanded(child: QuietButton('واتساب', icon: Icons.chat_outlined, color: c.success, onTap: () => whatsApp(context, phone))),
          ]),
        ],
      ]),
    );
  }
}

/// Opens a chat with a number as people write it here (07…), or a chat to pick when there is none.
Future<void> whatsApp(BuildContext context, String? phone, {String? text}) async {
  final digits = phone?.replaceAll(RegExp(r'\D'), '').replaceFirst(RegExp('^(00|0)'), '');
  final to = digits == null ? '' : digits.startsWith('7') && digits.length == 10 ? '964$digits' : digits;
  final ok = await launchUrl(Uri.https('wa.me', '/$to', text == null ? null : {'text': text}), mode: LaunchMode.externalApplication).catchError((_) => false);
  if (!ok && context.mounted) toast(context, 'ما انفتح الواتساب على هذا الموبايل', bad: true);
}
