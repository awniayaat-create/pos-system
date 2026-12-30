import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/api.dart';
import '../core/config.dart';
import '../core/brand.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'addresses.dart';
import 'auth.dart';
import 'cart.dart';
import 'help.dart';
import 'home.dart';
import 'invite.dart';
import 'points.dart';
import 'repeats.dart';
import 'state.dart';

class AccountPage extends StatelessWidget {
  const AccountPage({super.key});
  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final c = context.c;
    final top = MediaQuery.paddingOf(context).top;
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
      ClipPath(
        clipper: const Sweep(),
        child: Container(
          color: c.wall,
          padding: EdgeInsets.fromLTRB(20, top + 22, 20, 36),
          child: shop.signedIn
              ? Row(children: [
                  Container(width: 62, height: 62, alignment: Alignment.center, decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(22)), child: Text(shop.name.isEmpty ? '' : shop.name.characters.first, style: TextStyle(color: Palette.day.brand, fontSize: 27, fontWeight: FontWeight.w700))),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(shop.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: Colors.white, fontSize: 21, fontWeight: FontWeight.w700)),
                      Text(shop.phone, textDirection: TextDirection.ltr, style: const TextStyle(color: Color(0xFFD5DDFF))),
                    ]),
                  ),
                  RoundButton(Icons.edit_rounded, label: 'تغيير الاسم', background: Colors.white24, color: Colors.white, size: 42, onTap: () => _rename(context)),
                ])
              : Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Text('هلا بيك بوميض', style: TextStyle(color: Colors.white, fontSize: 23, fontWeight: FontWeight.w700)),
                  const Text('سجل دخولك حتى تحفظ عناوينك وتتابع طلباتك', style: TextStyle(color: Color(0xFFD5DDFF))),
                  const SizedBox(height: 16),
                  Pressable(onTap: () => needAccount(context), child: Container(height: 48, padding: const EdgeInsets.symmetric(horizontal: 26), alignment: Alignment.center, width: 190, decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16)), child: Text('دخول أو حساب جديد', style: TextStyle(color: Palette.day.brand, fontWeight: FontWeight.w700)))),
                ]),
        ),
      ),
      Padding(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 0),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          if (shop.signedIn)
            _Group([
              _Row('pin', 'عناويني', value: shop.addresses.isEmpty ? null : '${shop.addresses.length}', onTap: () => go<void>(context, const AddressesPage())),
              if (shop.services.contains('points')) _Row('medal', 'نقاطي وأكوادي', value: shop.codes.isEmpty ? null : '${shop.codes.length}', onTap: () => go<void>(context, const PointsPage())),
              if (shop.services.contains('invite')) _Row('invite', 'ادعو أصدقاءك', onTap: () => go<void>(context, const InvitePage())),
              if (shop.services.contains('repeat')) _Row('repeat', 'طلباتي الأسبوعية', onTap: () => go<void>(context, const RepeatsPage())),
              _Row('heart', 'المفضلة', value: shop.favorites.isEmpty ? null : '${shop.favorites.length}', onTap: () => go<void>(context, const FavoritesPage())),
            ]),
          _Group([
            Padding(
              padding: const EdgeInsets.fromLTRB(14, 12, 14, 14),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                const Row(children: [Art('moon', size: 32), SizedBox(width: 12), Text('شكل التطبيق', style: TextStyle(fontWeight: FontWeight.w600))]),
                const SizedBox(height: 12),
                Segments(labels: const ['نهاري', 'ليلي', 'مثل الموبايل'], value: const [ThemeMode.light, ThemeMode.dark, ThemeMode.system].indexOf(shop.theme), onChanged: (v) => shop.setTheme(const [ThemeMode.light, ThemeMode.dark, ThemeMode.system][v])),
              ]),
            ),
            _Row('help', 'مركز المساعدة', onTap: () => go<void>(context, const HelpPage())),
            _Row('bolt', 'عن التطبيق', onTap: () => _about(context)),
          ]),
          if (shop.signedIn)
            _Group([
              ListTile(leading: Icon(Icons.logout_rounded, color: c.ink), title: const Text('خروج', style: TextStyle(fontWeight: FontWeight.w600)), onTap: () async => await confirm(context, 'تطلع من حسابك؟', yes: 'اطلع') ? shop.signOut() : null),
              ListTile(leading: Icon(Icons.delete_forever_outlined, color: c.danger), title: Text('احذف حسابي', style: TextStyle(fontWeight: FontWeight.w600, color: c.danger)), onTap: () => _delete(context)),
            ]),
        ]),
      ),
    ]);
  }

  void _about(BuildContext context) => sheet<void>(
        context,
        (context) => Padding(
          padding: const EdgeInsets.fromLTRB(24, 16, 24, 28),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Container(width: 92, height: 92, alignment: Alignment.center, decoration: BoxDecoration(color: Palette.day.brand, borderRadius: BorderRadius.circular(28)), child: const WameedMark(size: 68)),
            const SizedBox(height: 12),
            const Text(appName, style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
            Text('نسخة 1.0', style: TextStyle(color: context.c.muted)),
            const SizedBox(height: 14),
            if (context.shop.photoCredits != null) QuietButton('مصادر الصور', onTap: () => launchUrl(Uri.parse(context.shop.photoCredits!), mode: LaunchMode.externalApplication)),
            QuietButton('رخص البرامج المستخدمة', onTap: () => showLicensePage(context: context, applicationName: appName)),
          ]),
        ),
      );

  Future<void> _rename(BuildContext context) => _ask(context, 'شنو اسمك؟', 'احفظ', initial: context.readShop.name, least: 2, act: context.readShop.rename);

  Future<void> _delete(BuildContext context) async {
    if (!await confirm(context, 'تحذف حسابك نهائياً؟', text: 'تنحذف عناوينك ومفضلتك وما تكدر ترجعها.', yes: 'كمل', bad: true) || !context.mounted) return;
    await _ask(context, 'اكتب كلمة السر حتى نتأكد', 'احذف الحساب', secret: true, bad: true, least: 1, act: context.readShop.deleteAccount);
  }

  Future<void> _ask(BuildContext context, String title, String button, {String initial = '', bool secret = false, bool bad = false, required int least, required Future<void> Function(String) act}) =>
      sheet<void>(context, (_) => _AskSheet(title: title, button: button, initial: initial, secret: secret, bad: bad, least: least, act: act));
}

class _AskSheet extends StatefulWidget {
  const _AskSheet({required this.title, required this.button, required this.initial, required this.secret, required this.bad, required this.least, required this.act});
  final String title, button, initial;
  final bool secret, bad;
  final int least;
  final Future<void> Function(String) act;
  @override
  State<_AskSheet> createState() => _AskSheetState();
}

class _AskSheetState extends State<_AskSheet> {
  late final _text = TextEditingController(text: widget.initial);
  String? _error;
  bool _busy = false;
  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _go() async {
    final v = widget.secret ? _text.text : _text.text.trim();
    if (v.length < widget.least) return;
    setState(() => _busy = true);
    try {
      await widget.act(v);
      if (mounted) Navigator.pop(context);
    } on ApiError catch (e) {
      if (mounted) {
        setState(() {
          _error = e.message;
          _busy = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(20, 12, 20, 24),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text(widget.title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
          const SizedBox(height: 14),
          TextField(controller: _text, autofocus: true, obscureText: widget.secret, maxLength: 80, onSubmitted: (_) => _go(), decoration: InputDecoration(counterText: '', errorText: _error)),
          const SizedBox(height: 16),
          MainButton(widget.button, busy: _busy, color: widget.bad ? context.c.danger : null, onTap: _go),
        ]),
      );
}

class _Group extends StatelessWidget {
  const _Group(this.children);
  final List<Widget> children;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 14),
        child: Panel(
          padding: EdgeInsets.zero,
          child: Material(
            type: MaterialType.transparency,
            child: Column(children: [
              for (final (i, w) in children.indexed) ...[if (i > 0) const Divider(indent: 16, endIndent: 16), w],
            ]),
          ),
        ),
      );
}

class _Row extends StatelessWidget {
  const _Row(this.art, this.label, {this.value, required this.onTap});
  final String art, label;
  final String? value;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 2),
        leading: Art(art, size: 32),
        title: Text(label, style: const TextStyle(fontWeight: FontWeight.w600)),
        trailing: Row(mainAxisSize: MainAxisSize.min, children: [if (value != null) Text(value!, textDirection: TextDirection.ltr, style: TextStyle(color: context.c.muted, fontSize: 14)), Icon(Icons.chevron_right_rounded, color: context.c.muted)]),
        onTap: onTap,
      );
}

class FavoritesPage extends StatelessWidget {
  const FavoritesPage({super.key});
  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final list = [for (final s in shop.stores) if (shop.favorites.contains(s.id)) s];
    return Scaffold(
      appBar: AppBar(title: const Text('المفضلة')),
      body: list.isEmpty
          ? const Blank(art: 'heart', title: 'ما عندك مفضلة بعد', text: 'اضغط القلب على المحل اللي يعجبك وتلكاه هنا.')
          : ListView.separated(padding: const EdgeInsets.all(20), itemCount: list.length, separatorBuilder: (_, _) => const SizedBox(height: 16), itemBuilder: (_, i) => Rise(index: i, child: StoreCard(list[i], from: 'fav'))),
    );
  }
}
