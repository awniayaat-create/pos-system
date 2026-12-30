import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/models.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'cart.dart';
import 'services.dart';
import 'state.dart';

const problemKinds = {
  'missing': ('ناقص شي', 'bags'),
  'wrong': ('وصل شي غلط', 'swap'),
  'quality': ('الأكل بارد أو مو زين', 'plate'),
  'late': ('تأخر هواي', 'clock'),
  'not_arrived': ('ما وصل الطلب', 'package'),
  'driver': ('السايق', 'scooter'),
  'price': ('السعر أو الفلوس', 'money'),
  'other': ('شي ثاني', 'chat'),
};

/// "عندي مشكلة": what is wrong, a word about it, and a photo. It reaches the shop's management with the order.
class ProblemPage extends StatefulWidget {
  const ProblemPage(this.order, {super.key});
  final Order order;
  @override
  State<ProblemPage> createState() => _ProblemPageState();
}

class _ProblemPageState extends State<ProblemPage> {
  late String? _kind = widget.order.problem?['kind'] as String?;
  late final _note = TextEditingController(text: widget.order.problem?['note'] as String?);
  Uint8List? _photo;
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _pick() async {
    final from = await sheet<ImageSource>(
      context,
      (context) => Column(mainAxisSize: MainAxisSize.min, children: [
        for (final (source, label, icon) in const [(ImageSource.camera, 'صور هسه', Icons.photo_camera_outlined), (ImageSource.gallery, 'اختار من الصور', Icons.photo_library_outlined)])
          ListTile(contentPadding: const EdgeInsets.symmetric(horizontal: 24), leading: Icon(icon, color: context.c.brand), title: Text(label, style: const TextStyle(fontWeight: FontWeight.w600)), onTap: () => Navigator.pop(context, source)),
        const SizedBox(height: 16),
      ]),
    );
    if (from == null) return;
    try {
      // Small enough for a slow network, clear enough to see what is wrong.
      final file = await ImagePicker().pickImage(source: from, maxWidth: 1400, maxHeight: 1400, imageQuality: 78);
      final bytes = await file?.readAsBytes();
      if (bytes != null && mounted) setState(() => _photo = bytes);
    } on PlatformException {
      if (mounted) toast(context, 'ما كدرنا نفتح الكاميرا أو الصور. اسمح للتطبيق من إعدادات الموبايل.', bad: true);
    }
  }

  Future<void> _send() async {
    if (_kind == 'other' && _note.text.trim().isEmpty) {
      setState(() => _error = 'اكتب شنو صار');
      return;
    }
    setState(() => _busy = true);
    try {
      final o = await context.readShop.report(widget.order.uuid, _kind!, _note.text.trim(), _photo == null ? null : (field: 'photo', name: _photo!.length > 3 && _photo![0] == 0x89 ? 'photo.png' : 'photo.jpg', bytes: _photo!));
      if (!mounted) return;
      HapticFeedback.mediumImpact();
      Navigator.pop(context, o);
      toast(context, 'وصلتنا مشكلتك، ونجاوبك هنا بالتطبيق.');
    } on ApiError catch (e) {
      if (mounted) toast(context, e.message, bad: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Scaffold(
      appBar: AppBar(title: const Text('عندي مشكلة')),
      body: ListView(padding: const EdgeInsets.fromLTRB(20, 8, 20, 24), children: [
        Text('طلبك من ${widget.order.storeName}، رقم ${widget.order.number}', style: TextStyle(color: c.muted)),
        const Heading('شنو صار؟', padding: EdgeInsets.fromLTRB(0, 16, 0, 12)),
        GridView.count(
          crossAxisCount: 2,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          mainAxisSpacing: 10,
          crossAxisSpacing: 10,
          childAspectRatio: 2.35 / MediaQuery.textScalerOf(context).scale(1).clamp(1, 1.6),
          children: [
            for (final k in problemKinds.entries)
              Semantics(
                selected: _kind == k.key,
                child: Pressable(
                  haptic: true,
                  label: k.value.$1,
                  onTap: () => setState(() => _kind = k.key),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 180),
                    padding: const EdgeInsets.symmetric(horizontal: 12),
                    decoration: BoxDecoration(color: _kind == k.key ? c.brandSoft : c.surface, borderRadius: BorderRadius.circular(18), border: Border.all(color: _kind == k.key ? c.brand : c.line, width: _kind == k.key ? 1.8 : 1)),
                    child: ExcludeSemantics(child: Row(children: [Art(k.value.$2, size: 32), const SizedBox(width: 10), Expanded(child: Text(k.value.$1, maxLines: 2, style: const TextStyle(height: 1.3, fontWeight: FontWeight.w600, fontSize: 14)))])),
                  ),
                ),
              ),
          ],
        ),
        const SizedBox(height: 18),
        TextField(controller: _note, maxLength: 500, minLines: 3, maxLines: 6, onChanged: (_) => _error == null ? null : setState(() => _error = null), decoration: InputDecoration(hintText: 'احچيلنا شنو صار، مثلاً: الطلب وصل بدون بطاطا', errorText: _error)),
        const SizedBox(height: 14),
        if (_photo == null)
          Pressable(
            onTap: _pick,
            child: Panel(
              child: Row(children: [
                const Art('camera', size: 40),
                const SizedBox(width: 12),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [const Text('ضيف صورة', style: TextStyle(fontWeight: FontWeight.w700)), Text('تساعدنا نحلها أسرع', style: TextStyle(color: c.muted, fontSize: 13))])),
                Icon(Icons.add_rounded, color: c.brand),
              ]),
            ),
          )
        else
          ClipRRect(
            borderRadius: BorderRadius.circular(20),
            child: Stack(children: [
              Image.memory(_photo!, height: 220, width: double.infinity, fit: BoxFit.cover),
              PositionedDirectional(top: 10, end: 10, child: RoundButton(Icons.close_rounded, label: 'شيل الصورة', onTap: () => setState(() => _photo = null))),
            ]),
          ),
        const SizedBox(height: 14),
        const Notice('الصورة والكلام توصل لإدارة التطبيق بس.', icon: Icons.lock_outline_rounded),
      ]),
      bottomNavigationBar: BottomBox(child: MainButton('أرسل', busy: _busy, onTap: _kind == null ? null : _send)),
    );
  }
}

/// What was said about an order, and the answer once there is one.
class ProblemCard extends StatelessWidget {
  const ProblemCard(this.problem, {super.key});
  final Json problem;
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final kind = problemKinds[problem['kind']] ?? problemKinds['other']!;
    final answer = problem['answer'] as String?, code = problem['code'] as String?;
    final color = answer != null ? c.success : c.goldInk;
    return Panel(
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Art(kind.$2, size: 34),
          const SizedBox(width: 10),
          Expanded(child: Text(kind.$1, style: const TextStyle(fontWeight: FontWeight.w700))),
          Tag(answer != null ? 'جاوبناك' : problem['state'] == 'seen' ? 'دا نتابعها' : 'وصلتنا', color: color),
        ]),
        if (problem['note'] != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('${problem['note']}', style: TextStyle(color: c.muted, height: 1.5))),
        if (problem['photo'] == true) const Padding(padding: EdgeInsets.only(top: 6), child: Row(children: [Icon(Icons.image_outlined, size: 17), SizedBox(width: 6), Text('وياها صورة', style: TextStyle(fontSize: 13))])),
        if (answer != null) ...[
          const Padding(padding: EdgeInsets.symmetric(vertical: 10), child: Divider()),
          Text(answer, style: const TextStyle(fontWeight: FontWeight.w600, height: 1.5)),
          if (code != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Row(children: [Art('ticket', size: 28, color: c.success), const SizedBox(width: 8), Expanded(child: Text('عوضناك بخصم على طلبك الجاي، تلكاه جاهز بالسلة.', style: TextStyle(color: c.success, fontWeight: FontWeight.w600, fontSize: 13.5)))]),
            ),
        ],
      ]),
    );
  }
}
