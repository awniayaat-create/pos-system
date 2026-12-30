import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/config.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'help.dart';
import 'services.dart';
import 'state.dart';

/// Invite a friend: the code, a way to send it, and how many came.
class InvitePage extends StatefulWidget {
  const InvitePage({super.key});
  @override
  State<InvitePage> createState() => _InvitePageState();
}

class _InvitePageState extends State<InvitePage> {
  Json? _data;
  ApiError? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final d = await context.readShop.api.get('market/invite');
      if (mounted) setState(() { _data = d; _error = null; });
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(appBar: AppBar(title: const Text('ادعو أصدقاءك')), body: Loaded(data: _data, error: _error, retry: _load, builder: _page));

  Widget _page(Json d) {
    final c = context.c;
    final code = '${d['code']}', amount = money(d['amount'] as int), least = d['min_order'] as int, friends = d['friends'] as int, rewarded = d['rewarded'] as int;
    final words = 'جرب $appName. اكتب رمزي $code من تسوي حساب، وتاخذ خصم $amount على أول طلب.\n$server/download';
    return ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 32), children: [
      const Center(child: Floating(child: Art('invite', size: 120))),
      const SizedBox(height: 8),
      Text('خصم $amount إلك ولصديقك', textAlign: TextAlign.center, style: const TextStyle(fontSize: 23, height: 1.4, fontWeight: FontWeight.w700)),
      Text('صديقك ياخذه من يسوي حساب، وانت تاخذه من يوصل أول طلب إله.', textAlign: TextAlign.center, style: TextStyle(color: c.muted, height: 1.6)),
      const SizedBox(height: 20),
      Pressable(
        haptic: true,
        label: 'انسخ رمزك $code',
        onTap: () {
          Clipboard.setData(ClipboardData(text: code));
          toast(context, 'انتسخ رمزك');
        },
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 18, horizontal: 18),
          decoration: BoxDecoration(color: c.brandSoft, borderRadius: BorderRadius.circular(22), border: Border.all(color: c.brand, width: 1.5)),
          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Text(code, textDirection: TextDirection.ltr, style: TextStyle(fontSize: 32, letterSpacing: 7, height: 1.2, fontWeight: FontWeight.w700, color: c.brand)),
            const SizedBox(width: 14),
            Icon(Icons.copy_rounded, color: c.brand),
          ]),
        ),
      ),
      const SizedBox(height: 14),
      MainButton('أرسله بالواتساب', icon: Icons.send_rounded, onTap: () => whatsApp(context, null, text: words)),
      const SizedBox(height: 10),
      QuietButton('انسخ الدعوة كاملة', icon: Icons.content_copy_rounded, onTap: () {
        Clipboard.setData(ClipboardData(text: words));
        toast(context, 'انتسخت الدعوة، ألصقها وين تريد');
      }),
      const SizedBox(height: 20),
      Row(children: [
        for (final (n, label) in [(friends, 'أصدقاء سجلوا برمزك'), (rewarded, 'مكافآت وصلتك')]) ...[
          if (label.startsWith('مكافآت')) const SizedBox(width: 12),
          Expanded(child: Panel(child: Column(children: [Rolling('$n', style: TextStyle(fontFamily: 'Plex', fontSize: 30, fontWeight: FontWeight.w700, color: c.brand)), Text(label, textAlign: TextAlign.center, style: TextStyle(color: c.muted, fontSize: 13))]))),
        ],
      ]),
      const SizedBox(height: 14),
      Notice('${least > 0 ? 'الخصم للطلب بـ ${money(least)} أو أكثر. ' : ''}كل رقم موبايل ينحسب مرة وحدة، وأكوادك تلكاها جاهزة بالسلة.', icon: Icons.info_outline_rounded),
    ]);
  }
}
