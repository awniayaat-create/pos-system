import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'home.dart';
import 'state.dart';
import 'store_page.dart';

class SearchPage extends StatefulWidget {
  const SearchPage({super.key});
  @override
  State<SearchPage> createState() => SearchPageState();
}

class SearchPageState extends State<SearchPage> {
  final _text = TextEditingController();
  final _focus = FocusNode();
  Timer? _wait;
  int _ask = 0;
  (List<Store>, List<Item>)? _found;
  ApiError? _error;
  bool _busy = false;

  /// The search on the home page was tapped: open the keyboard here.
  void focus() => _focus.requestFocus();

  @override
  void dispose() {
    _wait?.cancel();
    _text.dispose();
    _focus.dispose();
    super.dispose();
  }

  void _changed(String v) {
    _wait?.cancel();
    if (v.trim().isEmpty) {
      _ask++;
      setState(() {
        _found = null;
        _busy = false;
        _error = null;
      });
      return;
    }
    setState(() => _busy = true);
    _wait = Timer(const Duration(milliseconds: 320), () => _run(v.trim()));
  }

  Future<void> _run(String q) async {
    final ask = ++_ask;
    final shop = context.readShop;
    try {
      final found = await shop.search(q);
      if (!mounted || ask != _ask) return;
      setState(() {
        _found = found;
        _error = null;
      });
    } on ApiError catch (e) {
      if (mounted && ask == _ask) setState(() => _error = e);
    } finally {
      if (mounted && ask == _ask) setState(() => _busy = false);
    }
  }

  void _use(String q) {
    _text.text = q;
    _changed(q);
    _focus.unfocus();
  }

  void _open(Store? store, {int? item}) {
    if (store == null) return;
    context.readShop.rememberSearch(_text.text.trim());
    go(context, StorePage(store: store, from: 'search', openItem: item));
  }

  @override
  Widget build(BuildContext context) {
    final shop = context.shop;
    final c = context.c;
    final found = _found;
    return SafeArea(
      bottom: false,
      child: Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 14, 20, 0),
          child: TextField(
            controller: _text,
            focusNode: _focus,
            onChanged: _changed,
            textInputAction: TextInputAction.search,
            decoration: InputDecoration(
              hintText: 'مطعم، أكلة، أو صنف',
              prefixIcon: const Icon(Icons.search_rounded),
              suffixIcon: _text.text.isEmpty
                  ? null
                  : IconButton(tooltip: 'امسح', icon: const Icon(Icons.close_rounded), onPressed: () {
                      _text.clear();
                      _changed('');
                    }),
            ),
          ),
        ),
        SizedBox(height: 3, child: _busy ? LinearProgressIndicator(color: c.brand, backgroundColor: Colors.transparent) : null),
        Expanded(
          child: _error != null
              ? Blank(art: 'search', title: 'ما كملنا البحث', text: _error!.message, action: 'حاول مرة ثانية', onAction: () => _changed(_text.text))
              : found == null
                  ? ListView(padding: const EdgeInsets.fromLTRB(20, 14, 20, 130), children: [
                      if (shop.recentSearches.isNotEmpty) ...[
                        Heading('بحثت عنه قبل', padding: const EdgeInsets.only(bottom: 6), action: 'امسحها', onAction: () => setState(shop.forgetSearches)),
                        for (final q in shop.recentSearches) ListTile(contentPadding: EdgeInsets.zero, leading: Icon(Icons.history_rounded, color: c.muted), title: Text(q), onTap: () => _use(q)),
                        const SizedBox(height: 14),
                      ],
                      const Heading('جرب هذني', padding: EdgeInsets.only(bottom: 12)),
                      Wrap(spacing: 9, runSpacing: 9, children: [
                        for (final (i, t) in shop.tags.indexed)
                          Rise(index: i, child: Pressable(onTap: () => _use(t), child: Container(padding: const EdgeInsets.symmetric(horizontal: 17, vertical: 10), decoration: BoxDecoration(color: c.surface, borderRadius: BorderRadius.circular(14), border: Border.all(color: c.line)), child: Text(t, style: const TextStyle(fontWeight: FontWeight.w600))))),
                      ]),
                    ])
                  : found.$1.isEmpty && found.$2.isEmpty
                      ? Blank(art: 'search', title: 'ما لكينا "${_text.text}"', text: 'جرب كلمة أقصر أو اسم ثاني.')
                      : ListView(padding: const EdgeInsets.fromLTRB(20, 10, 20, 130), children: [
                          if (found.$1.isNotEmpty) const Heading('محلات', padding: EdgeInsets.only(bottom: 6)),
                          for (final (i, s) in found.$1.indexed)
                            Rise(
                              key: ValueKey('s${s.id}'),
                              index: i,
                              child: ListTile(
                                contentPadding: const EdgeInsets.symmetric(vertical: 4),
                                leading: SizedBox.square(dimension: 56, child: Photo(url: s.logo, art: s.art, color: s.color, artSize: 42, radius: 16)),
                                title: Text(s.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                                subtitle: Text(s.open ? s.tags.join('، ') : closedText(s), style: TextStyle(color: c.muted)),
                                trailing: Stars(s),
                                onTap: () => _open(s),
                              ),
                            ),
                          if (found.$2.isNotEmpty) const Heading('أصناف', padding: EdgeInsets.only(top: 16, bottom: 6)),
                          for (final (i, item) in found.$2.indexed)
                            Rise(
                              key: ValueKey('i${item.id}'),
                              index: i,
                              child: ListTile(
                                contentPadding: const EdgeInsets.symmetric(vertical: 4),
                                leading: SizedBox.square(dimension: 56, child: Photo(url: item.image, art: item.art, artSize: 42, radius: 16)),
                                title: Text(item.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                                subtitle: Text(item.storeName, style: TextStyle(color: c.muted)),
                                trailing: Text(money(item.price), style: TextStyle(color: c.brand, fontWeight: FontWeight.w700, fontSize: 14)),
                                onTap: () => _open(shop.stores.where((s) => s.id == item.storeId).firstOrNull, item: item.id),
                              ),
                            ),
                        ]),
        ),
      ]),
    );
  }
}
