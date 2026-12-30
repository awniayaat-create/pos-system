import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'auth.dart';
import 'home.dart';
import 'points.dart';
import 'services.dart';
import 'state.dart';
import 'tracking.dart';

String noticeArt(Object? kind) => switch (kind) {
      'accepted' => 'chef',
      'ready' => 'bags',
      'out' => 'scooter',
      'delivered' => 'house',
      'cancelled' => 'receipt',
      'problem' => 'headphone',
      'invite' => 'gift',
      'repeat' => 'repeat',
      _ => 'bell',
    };

/// Everything the app told the customer: their orders' steps, answers and rewards.
class NoticesPage extends StatefulWidget {
  const NoticesPage({super.key});
  @override
  State<NoticesPage> createState() => _NoticesPageState();
}

class _NoticesPageState extends State<NoticesPage> {
  List<Json>? _list;
  ApiError? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final shop = context.readShop;
    if (!shop.signedIn) return;
    try {
      final list = await shop.notices();
      if (!mounted) return;
      setState(() {
        _list = list; // the dots stay for this visit
        _error = null;
      });
      if (list.isNotEmpty) await shop.readNotices(list.first['id'] as int);
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: const Text('الإشعارات')),
      body: !context.shop.signedIn
          ? Blank(art: 'bell', title: 'إشعاراتك تصير هنا', text: 'سجل دخولك حتى نخبرك وين وصل طلبك.', action: 'دخول', onAction: () async => await needAccount(context) ? _load() : null)
          : Loaded(
              data: list == null ? null : const {},
              error: _error,
              retry: _load,
              builder: (_) => RefreshIndicator(
                onRefresh: _load,
                child: list!.isEmpty
                    ? LayoutBuilder(builder: (_, box) => ListView(children: [SizedBox(height: box.maxHeight, child: const Blank(art: 'bell', title: 'ماكو إشعارات بعد', text: 'من تطلب، نخبرك هنا بكل خطوة لحد الباب.'))]))
                    : ListView.separated(padding: const EdgeInsets.fromLTRB(20, 8, 20, 32), itemCount: list.length, separatorBuilder: (_, _) => const SizedBox(height: 10), itemBuilder: (_, i) => Rise(index: i, child: _NoticeCard(list[i]))),
              ),
            ),
    );
  }
}

class _NoticeCard extends StatelessWidget {
  const _NoticeCard(this.n);
  final Json n;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final fresh = n['read'] != true;
    final at = DateTime.parse('${n['at']}');
    return Pressable(
      onTap: () => openNotice(context, n),
      child: Panel(
        color: fresh ? c.brandSoft : null,
        border: !fresh,
        padding: const EdgeInsets.all(14),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Art(noticeArt(n['kind']), size: 38),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('${n['title']}', style: const TextStyle(fontWeight: FontWeight.w700, height: 1.4)),
              if (n['body'] != null) Text('${n['body']}', style: TextStyle(color: c.muted, height: 1.5, fontSize: 13.5)),
              const SizedBox(height: 4),
              Text('${day(at)}، ${clock(at)}', style: TextStyle(color: c.muted, fontSize: 12)),
            ]),
          ),
          if (fresh) Container(width: 9, height: 9, margin: const EdgeInsets.only(top: 7), decoration: BoxDecoration(color: c.brand, shape: BoxShape.circle)),
        ]),
      ),
    );
  }
}

/// Goes to what a notice is about.
Future<void> openNotice(BuildContext context, Json n) async {
  final uuid = n['order_uuid'] as String?;
  if (uuid == null) {
    if (n['kind'] == 'invite') await go<void>(context, const PointsPage());
    return;
  }
  try {
    final order = await context.readShop.order(uuid);
    if (context.mounted) await go<void>(context, TrackingPage(order: order));
  } on ApiError catch (e) {
    if (context.mounted) toast(context, e.message, bad: true);
  }
}

/// The bell on the home page, with how many are new.
class BellButton extends StatelessWidget {
  const BellButton({super.key});
  @override
  Widget build(BuildContext context) {
    final n = context.shop.unread;
    return Stack(clipBehavior: Clip.none, children: [
      RoundButton(Icons.notifications_none_rounded, label: n == 0 ? 'الإشعارات' : 'الإشعارات، $n جديدة', background: Colors.white24, color: Colors.white, size: 42, onTap: () => go<void>(context, const NoticesPage())),
      if (n > 0)
        PositionedDirectional(
          top: -3,
          end: -3,
          child: IgnorePointer(child: Container(constraints: const BoxConstraints(minWidth: 20), height: 20, alignment: Alignment.center, padding: const EdgeInsets.symmetric(horizontal: 5), decoration: BoxDecoration(color: Palette.day.gold, borderRadius: BorderRadius.circular(10)), child: Text(n > 9 ? '9+' : '$n', style: const TextStyle(fontSize: 11.5, height: 1.2, fontWeight: FontWeight.w700, color: Color(0xFF11183A))))),
        ),
    ]);
  }
}
