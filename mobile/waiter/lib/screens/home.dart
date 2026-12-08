import 'package:material_ui/material_ui.dart';

import '../api.dart';
import '../session.dart';
import '../strings.dart';
import '../theme.dart';
import 'floor.dart';
import 'language_button.dart';
import 'sound_sheet.dart';
import 'web_screen.dart';

/// What each screen looks like on the home page.
const screenIcons = <String, IconData>{
  'waiter': Icons.table_restaurant_outlined,
  'cashier': Icons.point_of_sale_outlined,
  'kitchen': Icons.soup_kitchen_outlined,
  'manager': Icons.insights_outlined,
  'stock': Icons.inventory_2_outlined,
  'store_map': Icons.view_in_ar_outlined,
  'dashboard': Icons.dashboard_outlined,
};

/// The app's home: the screens this user may open. A screen can be set to open by itself
/// when the app starts (a shop PC that is always the cashier).
class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key, required this.session, required this.onSignedOut});
  final Session session;
  final VoidCallback onSignedOut;

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  List<AppScreen>? _screens;
  String? _error;
  bool _started = false;

  Api get _api => widget.session.api!;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      // A server older than the app hub has the waiter's tables only.
      final screens = await _api.screens() ?? const [AppScreen('waiter', native: true)];
      if (!mounted) return;
      setState(() => _screens = screens);
      _autoStart(screens);
    } on ApiError catch (e) {
      if (e.reason == 'unauthenticated') return _signOut();
      if (mounted) setState(() => _error = tr('no_server'));
    }
  }

  /// The chosen start screen, or the waiter's tables when that is all a waiter has.
  void _autoStart(List<AppScreen> screens) {
    if (_started) return;
    _started = true;
    final keys = screens.map((s) => s.key).toList();
    final start = widget.session.startScreen;
    final only = keys.where((k) => k != 'dashboard').toList();
    final key = start != null && keys.contains(start) ? start : (only.length == 1 && only.first == 'waiter' ? 'waiter' : null);
    if (key != null) WidgetsBinding.instance.addPostFrameCallback((_) => _open(screens.firstWhere((s) => s.key == key)));
  }

  Future<void> _signOut() async {
    if (mounted) Navigator.of(context).popUntil((r) => r.isFirst);
    await widget.session.signOut();
    widget.onSignedOut();
  }

  void _open(AppScreen s) {
    if (!mounted) return;
    Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => s.native
          ? FloorScreen(session: widget.session, onSignedOut: _signOut)
          : WebScreen(api: _api, screen: s.key, title: tr('screen_${s.key}')),
    ));
  }

  void _toggleStart(String key) {
    final now = widget.session.startScreen == key ? null : key;
    widget.session.startScreen = now;
    setState(() {});
    ScaffoldMessenger.of(context)
      ..clearSnackBars()
      ..showSnackBar(SnackBar(content: Text(tr(now == null ? 'start_off' : 'start_on', {'screen': tr('screen_$key')})), behavior: SnackBarBehavior.floating));
  }

  @override
  Widget build(BuildContext context) {
    final screens = _screens;
    return Scaffold(
      appBar: AppBar(
        title: Row(children: [
          Container(
            width: 28,
            height: 28,
            decoration: BoxDecoration(color: nuqtaPrimary, borderRadius: BorderRadius.circular(8)),
            child: Center(child: Container(width: 9, height: 9, decoration: const BoxDecoration(color: Colors.white, shape: BoxShape.circle))),
          ),
          const SizedBox(width: 10),
          Text(tr('app')),
        ]),
        actions: [
          LanguageButton(session: widget.session),
          IconButton(tooltip: tr('sound'), icon: const Icon(Icons.volume_up_outlined), onPressed: () => showSoundSheet(context)),
          IconButton(tooltip: tr('logout'), icon: const Icon(Icons.logout), onPressed: _signOut),
        ],
      ),
      body: SafeArea(
        child: screens == null
            ? Center(
                child: _error == null
                    ? const CircularProgressIndicator()
                    : Column(mainAxisSize: MainAxisSize.min, children: [
                        Text(_error!, textAlign: TextAlign.center),
                        const SizedBox(height: 12),
                        OutlinedButton(onPressed: _load, child: Text(tr('refresh'))),
                      ]),
              )
            : LayoutBuilder(builder: (context, box) {
                final cols = box.maxWidth > 900 ? 4 : (box.maxWidth > 560 ? 3 : 2);
                return ListView(padding: const EdgeInsets.all(16), children: [
                  Text(tr('home_hint'), style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: const Color(0xFF64748B))),
                  const SizedBox(height: 12),
                  GridView.count(
                    crossAxisCount: cols,
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    mainAxisSpacing: 12,
                    crossAxisSpacing: 12,
                    childAspectRatio: 1.15,
                    children: [for (final s in screens) _tile(context, s)],
                  ),
                  const SizedBox(height: 16),
                  Text(widget.session.server ?? '', textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodySmall),
                ]);
              }),
      ),
    );
  }

  Widget _tile(BuildContext context, AppScreen s) {
    final start = widget.session.startScreen == s.key;
    return Material(
      color: Colors.white,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: start ? nuqtaPrimary : const Color(0xFFE2E8F0), width: start ? 2 : 1)),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: () => _open(s),
        child: Stack(children: [
          Padding(
            padding: const EdgeInsets.all(14),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Container(
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(color: nuqtaPrimary.withValues(alpha: 0.08), borderRadius: BorderRadius.circular(12)),
                child: Icon(screenIcons[s.key] ?? Icons.open_in_new, color: nuqtaPrimary, size: 26),
              ),
              const Spacer(),
              Text(tr('screen_${s.key}'), style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
              const SizedBox(height: 2),
              Text(tr('screen_${s.key}_hint'), maxLines: 2, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.bodySmall),
            ]),
          ),
          PositionedDirectional(
            top: 2,
            end: 2,
            child: IconButton(
              tooltip: tr('start_here'),
              icon: Icon(start ? Icons.push_pin : Icons.push_pin_outlined, size: 18, color: start ? nuqtaPrimary : const Color(0xFF94A3B8)),
              onPressed: () => _toggleStart(s.key),
            ),
          ),
        ]),
      ),
    );
  }
}
