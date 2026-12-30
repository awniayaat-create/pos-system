import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/format.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'home.dart';
import 'jobs.dart';
import 'join.dart';
import 'points.dart';
import 'state.dart';
import 'wheel.dart';

/// "خدماتنا" on the home page: what the app does besides delivering.
class ServicesRow extends StatelessWidget {
  const ServicesRow({super.key});

  static const all = [
    (key: 'jobs', label: 'باحثون عن العمل', art: 'jobs', fresh: true, colors: [Color(0xFFF0935B), Color(0xFFC2571A)]),
    (key: 'join', label: 'انضم معنا', art: 'join', fresh: true, colors: [Color(0xFF55B383), Color(0xFF24784A)]),
    (key: 'wheel', label: 'عجلة الحظ', art: 'wheel', fresh: false, colors: [Color(0xFF6E85F5), Color(0xFF2340D9)]),
    (key: 'points', label: 'نقاطي', art: 'medal', fresh: false, colors: [Color(0xFFA583CF), Color(0xFF7450A3)]),
  ];

  static Widget _page(String key) => switch (key) { 'jobs' => const JobsPage(), 'join' => const JoinPage(), 'wheel' => const WheelPage(), _ => const PointsPage() };

  @override
  Widget build(BuildContext context) {
    final on = [for (final s in all) if (context.shop.services.contains(s.key)) s];
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const Heading('خدماتنا'),
      Padding(
        padding: const EdgeInsets.symmetric(horizontal: 20),
        child: IntrinsicHeight(
          child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            for (final (i, s) in on.indexed) ...[
              if (i > 0) const SizedBox(width: 10),
              Expanded(child: Rise(index: i, child: _Tile(label: s.label, art: s.art, fresh: s.fresh, colors: s.colors, onTap: () => go<void>(context, _page(s.key))))),
            ],
          ]),
        ),
      ),
    ]);
  }
}

class _Tile extends StatelessWidget {
  const _Tile({required this.label, required this.art, required this.fresh, required this.colors, required this.onTap});
  final String label, art;
  final bool fresh;
  final List<Color> colors;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Pressable(
      haptic: true,
      scale: .93,
      label: label,
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.fromLTRB(7, 7, 7, 10),
        decoration: BoxDecoration(color: c.surface, borderRadius: BorderRadius.circular(22), border: Border.all(color: c.line)),
        child: ExcludeSemantics(
          child: Column(children: [
            Stack(clipBehavior: Clip.none, children: [
              Container(
                height: 66,
                alignment: Alignment.center,
                decoration: BoxDecoration(gradient: LinearGradient(begin: Alignment.topRight, end: Alignment.bottomLeft, colors: colors), borderRadius: BorderRadius.circular(16)),
                child: Art.light(art, size: 40),
              ),
              if (fresh)
                PositionedDirectional(
                  top: -15,
                  start: -3,
                  child: Container(padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 1), decoration: BoxDecoration(color: Palette.day.gold, borderRadius: BorderRadius.circular(8), border: Border.all(color: c.surface, width: 2)), child: const Text('جديد', style: TextStyle(fontSize: 10.5, height: 1.4, fontWeight: FontWeight.w700, color: Color(0xFF11183A)))),
                ),
            ]),
            const SizedBox(height: 8),
            Expanded(child: Center(child: Text(label, maxLines: 2, textAlign: TextAlign.center, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12.5, height: 1.35, fontWeight: FontWeight.w600)))),
          ]),
        ),
      ),
    );
  }
}

/// Loads a page's content, with bones while it waits and a way to try again.
class Loaded extends StatelessWidget {
  const Loaded({super.key, required this.data, required this.error, required this.retry, required this.builder});
  final Json? data;
  final ApiError? error;
  final VoidCallback retry;
  final Widget Function(Json) builder;
  @override
  Widget build(BuildContext context) {
    if (data case final data?) return builder(data);
    if (error case final e?) return Blank(art: 'offline', title: 'ما وصلنا للخادم', text: e.message, action: 'حاول مرة ثانية', onAction: retry);
    return Shimmer(child: ListView(physics: const NeverScrollableScrollPhysics(), padding: const EdgeInsets.all(20), children: [for (final h in const [70.0, 120.0, 120.0, 120.0, 120.0]) Padding(padding: const EdgeInsets.only(bottom: 14), child: Bone(height: h, radius: 20))]));
  }
}

/// A code of the customer's own, ready to copy.
class CodeTicket extends StatelessWidget {
  const CodeTicket(this.code, {super.key});
  final Json code;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final least = code['min_order'] as int? ?? 0;
    return Panel(
      color: c.success.withValues(alpha: .1),
      border: false,
      padding: const EdgeInsetsDirectional.fromSTEB(14, 12, 8, 12),
      child: Row(children: [
        Art('ticket', size: 38, color: c.success),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${code['title']}', style: const TextStyle(fontWeight: FontWeight.w700)),
            Text('${code['code']}', textDirection: TextDirection.ltr, style: TextStyle(fontSize: 18, letterSpacing: 2, fontWeight: FontWeight.w700, color: c.success)),
            Text([if (code['ends_on'] != null) 'صالح لحد ${dateOf('${code['ends_on']}')}', if (least > 0) 'للطلب فوك ${money(least)}'].join('، '), style: TextStyle(color: c.muted, fontSize: 12.5)),
          ]),
        ),
        IconButton(
          tooltip: 'انسخ الكود',
          icon: Icon(Icons.copy_rounded, color: c.success),
          onPressed: () {
            Clipboard.setData(ClipboardData(text: '${code['code']}'));
            toast(context, 'انتسخ الكود. تلكاه جاهز بالسلة هم.');
          },
        ),
      ]),
    );
  }
}

/// A form's field with its name above it.
class Labelled extends StatelessWidget {
  const Labelled(this.label, {super.key, required this.child});
  final String label;
  final Widget child;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 16),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [Padding(padding: const EdgeInsetsDirectional.only(start: 4, bottom: 7), child: Text(label, style: const TextStyle(fontWeight: FontWeight.w600))), child]),
      );
}

/// Opens a sheet to choose one of [options] (key → words).
class PickField extends StatelessWidget {
  const PickField({super.key, required this.title, required this.options, required this.value, required this.onChanged, this.error});
  final String title;
  final Map<String, String> options;
  final String? value, error;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => Pressable(
        scale: .985,
        label: title,
        onTap: () async {
          FocusScope.of(context).unfocus();
          final picked = await sheet<String>(
            context,
            (context) => ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(12, 8, 12, 24), children: [
              Padding(padding: const EdgeInsets.fromLTRB(12, 4, 12, 10), child: Text(title, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700))),
              for (final o in options.entries)
                ListTile(
                  shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
                  title: Text(o.value, style: TextStyle(fontWeight: o.key == value ? FontWeight.w700 : FontWeight.w500, color: o.key == value ? context.c.brand : null)),
                  trailing: o.key == value ? Icon(Icons.check_rounded, color: context.c.brand) : null,
                  onTap: () => Navigator.pop(context, o.key),
                ),
            ]),
          );
          if (picked != null) onChanged(picked);
        },
        child: InputDecorator(
          isEmpty: value == null,
          decoration: InputDecoration(hintText: title, errorText: error, suffixIcon: const Icon(Icons.keyboard_arrow_down_rounded)),
          child: value == null ? null : Text(options[value] ?? value!, maxLines: 1, overflow: TextOverflow.ellipsis),
        ),
      );
}

/// Something to know before going on.
class Notice extends StatelessWidget {
  const Notice(this.text, {super.key, this.icon = Icons.gpp_maybe_outlined, this.color});
  final String text;
  final IconData icon;
  final Color? color;
  @override
  Widget build(BuildContext context) {
    final ink = color ?? context.c.goldInk;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(color: color == null ? context.c.gold.withValues(alpha: .2) : ink.withValues(alpha: .12), borderRadius: BorderRadius.circular(16)),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [Icon(icon, color: ink, size: 22), const SizedBox(width: 10), Expanded(child: Text(text, style: const TextStyle(height: 1.55, fontSize: 13.5)))]),
    );
  }
}
