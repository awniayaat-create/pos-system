import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/brand.dart';
import '../core/ride.dart';
import '../core/config.dart';
import '../core/print/printer_page.dart';
import '../core/theme.dart';
import '../core/wide.dart';
import '../core/widgets.dart';
import '../demo/demo.dart';
import 'driver.dart';
import 'restaurant.dart';
import 'state.dart';

class PartnerApp extends StatelessWidget {
  const PartnerApp(this.work, {super.key, this.opening = true});
  final Work work;
  final bool opening;
  @override
  Widget build(BuildContext context) => WorkScope(
        work: work,
        child: Builder(
          builder: (context) => MaterialApp(
            title: partnerName,
            debugShowCheckedModeBanner: false,
            scrollBehavior: const AnyPointer(),
            builder: (_, child) => Wide(name: partnerName, line: 'للسواق والمطاعم والمحلات', child: child!),
            locale: const Locale('ar'),
            supportedLocales: const [Locale('ar')],
            localizationsDelegates: GlobalMaterialLocalizations.delegates,
            theme: appTheme(Brightness.light),
            darkTheme: appTheme(Brightness.dark),
            themeMode: context.work.theme,
            home: _Start(opening: opening),
          ),
        ),
      );
}

class _Start extends StatefulWidget {
  const _Start({required this.opening});
  final bool opening;
  @override
  State<_Start> createState() => _StartState();
}

class _StartState extends State<_Start> {
  late bool _opened = !widget.opening;
  @override
  Widget build(BuildContext context) {
    final work = context.work;
    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 420),
      child: !_opened
          ? Opening(subtitle: 'شركاء، للسواق والمطاعم والمحلات', onDone: () => setState(() => _opened = true))
          : !work.signedIn
              ? const SignIn()
              : work.isDriver
                  ? const DriverHome()
                  : const RestaurantHome(),
    );
  }
}

class SignIn extends StatefulWidget {
  const SignIn({super.key});
  @override
  State<SignIn> createState() => _SignInState();
}

class _SignInState extends State<SignIn> {
  final _email = TextEditingController(), _password = TextEditingController();
  bool _busy = false, _hidden = true;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _go() async {
    if (_busy) return;
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.readWork.signIn(_email.text.trim(), _password.text);
      TextInput.finishAutofillContext();
    } on ApiError catch (e) {
      HapticFeedback.mediumImpact();
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _try(String role) {
    (context.readWork.api.transport as DemoServer).role = role;
    _go();
  }

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    return Scaffold(
      body: AnnotatedRegion(
        value: SystemUiOverlayStyle.light,
        child: ListView(padding: EdgeInsets.zero, children: [
          ClipPath(
            clipper: const Sweep(depth: 30),
            child: Container(
              height: 270 + MediaQuery.paddingOf(context).top,
              color: c.wall,
              padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top),
              child: const Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                WameedMark(size: 104),
                SizedBox(height: 10),
                Text(partnerName, style: TextStyle(color: Colors.white, fontSize: 26, fontWeight: FontWeight.w700)),
                Text('للسواق والمطاعم والمحلات', style: TextStyle(color: Color(0xFFD5DDFF))),
              ]),
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(24),
            child: demo
                ? Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    const Text('نسخة تجربة', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
                    Text('الطلبات هنا مو حقيقية. اختار الشاشة اللي تريد تجربها.', style: TextStyle(color: c.muted)),
                    const SizedBox(height: 20),
                    MainButton('جرب شاشة السايق', icon: Icons.delivery_dining_rounded, busy: _busy, onTap: () => _try('driver')),
                    const SizedBox(height: 12),
                    QuietButton('جرب شاشة المطعم', icon: Icons.storefront_rounded, height: 56, onTap: _busy ? null : () => _try('cashier')),
                    const SizedBox(height: 12),
                    QuietButton('جرب محل جديد يجهز قائمته', icon: Icons.edit_note_rounded, height: 56, onTap: _busy ? null : () => _try('seller')),
                  ])
                : AutofillGroup(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                      const Text('دخول الشركاء', style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700)),
                      Text('بنفس الحساب اللي سواه إلك مدير النظام.', style: TextStyle(color: c.muted)),
                      const SizedBox(height: 20),
                      TextField(controller: _email, keyboardType: TextInputType.emailAddress, textInputAction: TextInputAction.next, autofillHints: const [AutofillHints.username], decoration: const InputDecoration(labelText: 'رقم الموبايل أو الإيميل', prefixIcon: Icon(Icons.person_outline_rounded))),
                      const SizedBox(height: 14),
                      TextField(
                        controller: _password,
                        obscureText: _hidden,
                        autofillHints: const [AutofillHints.password],
                        onSubmitted: (_) => _go(),
                        decoration: InputDecoration(labelText: 'كلمة السر', prefixIcon: const Icon(Icons.lock_outline_rounded), errorText: _error, errorMaxLines: 3, suffixIcon: IconButton(tooltip: _hidden ? 'أظهر كلمة السر' : 'أخفي كلمة السر', icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined), onPressed: () => setState(() => _hidden = !_hidden))),
                      ),
                      const SizedBox(height: 22),
                      MainButton('دخول', busy: _busy, onTap: _go),
                      const SizedBox(height: 12),
                      QuietButton('أول مرة هنا؟ عندي رمز', icon: Icons.key_rounded, height: 56, onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => const ActivatePage()))),
                    ]),
                  ),
          ),
        ]),
      ),
    );
  }
}

/// "First time here": the number, the code the management sent, and a password nobody else knows.
class ActivatePage extends StatefulWidget {
  const ActivatePage({super.key});
  @override
  State<ActivatePage> createState() => _ActivatePageState();
}

class _ActivatePageState extends State<ActivatePage> {
  final _phone = TextEditingController(), _code = TextEditingController(), _password = TextEditingController();
  bool _busy = false, _hidden = true;
  String? _error;

  @override
  void dispose() {
    for (final t in [_phone, _code, _password]) {
      t.dispose();
    }
    super.dispose();
  }

  Future<void> _go() async {
    FocusScope.of(context).unfocus();
    if (_password.text.length < 8) return setState(() => _error = 'كلمة السر لازم 8 حروف أو أكثر.');
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.readWork.activate(_phone.text.trim(), _code.text.trim(), _password.text);
      TextInput.finishAutofillContext();
      if (mounted) Navigator.pop(context);
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('أول مرة هنا')),
        body: AutofillGroup(
          child: ListView(padding: const EdgeInsets.all(24), children: [
            const Center(child: Floating(child: Art('store', size: 92))),
            const SizedBox(height: 14),
            Text('اكتب رقمك والرمز اللي وصلك من الإدارة، واختار كلمة سر خاصة بيك.', textAlign: TextAlign.center, style: TextStyle(color: context.c.muted, height: 1.6)),
            const SizedBox(height: 22),
            TextField(controller: _phone, keyboardType: TextInputType.phone, textDirection: TextDirection.ltr, textInputAction: TextInputAction.next, autofillHints: const [AutofillHints.username], decoration: const InputDecoration(labelText: 'رقم الموبايل', prefixIcon: Icon(Icons.phone_rounded))),
            const SizedBox(height: 14),
            TextField(controller: _code, keyboardType: TextInputType.number, textDirection: TextDirection.ltr, textInputAction: TextInputAction.next, maxLength: 8, decoration: const InputDecoration(labelText: 'الرمز', counterText: '', prefixIcon: Icon(Icons.key_rounded))),
            const SizedBox(height: 14),
            TextField(
              controller: _password,
              obscureText: _hidden,
              autofillHints: const [AutofillHints.newPassword],
              onSubmitted: (_) => _go(),
              decoration: InputDecoration(labelText: 'كلمة سر جديدة', helperText: '8 حروف أو أكثر', prefixIcon: const Icon(Icons.lock_outline_rounded), errorText: _error, errorMaxLines: 3, suffixIcon: IconButton(tooltip: _hidden ? 'أظهر كلمة السر' : 'أخفي كلمة السر', icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined), onPressed: () => setState(() => _hidden = !_hidden))),
            ),
            const SizedBox(height: 22),
            MainButton('افتح حسابي', busy: _busy, onTap: _go),
          ]),
        ),
      );
}

/// The settings behind the person's name: look, and sign out.
Future<void> settings(BuildContext context) => sheet<void>(
      context,
      (sheetContext) => WorkScope(
        work: context.readWork,
        child: Builder(builder: (context) {
          final work = context.work;
          return Padding(
            padding: const EdgeInsets.fromLTRB(20, 10, 20, 24),
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Text(work.name, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
              const SizedBox(height: 16),
              Row(children: [
                for (final (i, (mode, label, icon)) in const [(ThemeMode.light, 'نهاري', Icons.light_mode_rounded), (ThemeMode.dark, 'ليلي', Icons.dark_mode_rounded), (ThemeMode.system, 'تلقائي', Icons.phone_android_rounded)].indexed) ...[
                  if (i > 0) const SizedBox(width: 8),
                  Expanded(child: QuietButton(label, icon: icon, color: work.theme == mode ? context.c.brand : null, onTap: () => work.setTheme(mode))),
                ],
              ]),
              const SizedBox(height: 12),
              QuietButton('جرب صوت التنبيه', icon: Icons.notifications_active_outlined, onTap: work.bell.ring),
              const SizedBox(height: 12),
              QuietButton('الطابعة', icon: Icons.print_outlined, onTap: () => Navigator.push(context, MaterialPageRoute<void>(builder: (_) => PrinterPage(work.prefs, restaurant: !work.isDriver)))),
              const SizedBox(height: 12),
              QuietButton('خروج', icon: Icons.logout_rounded, color: context.c.danger, onTap: () async {
                if (!await confirm(context, 'تطلع من الحساب؟', text: 'ما راح توصلك طلبات جديدة على هذا الجهاز.', yes: 'اطلع', bad: true)) return;
                if (sheetContext.mounted) Navigator.pop(sheetContext);
                await work.signOut();
              }),
            ]),
          );
        }),
      ),
    );

class Figure extends StatelessWidget {
  const Figure(this.value, this.label, {super.key});
  final String value, label;
  @override
  Widget build(BuildContext context) => Expanded(
        child: Column(children: [
          Rolling(value, style: const TextStyle(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w700)),
          Text(label, textAlign: TextAlign.center, style: const TextStyle(color: Color(0xFFD5DDFF), fontSize: 12.5)),
        ]),
      );
}

/// "Not connected" and the like, above the lists.
class Trouble extends StatelessWidget {
  const Trouble(this.text, {super.key, this.icon = Icons.wifi_off_rounded, this.onTap});
  final String text;
  final IconData icon;
  final VoidCallback? onTap;
  @override
  Widget build(BuildContext context) => Pressable(
        onTap: onTap,
        child: Container(
          margin: const EdgeInsets.fromLTRB(16, 12, 16, 0),
          padding: const EdgeInsets.all(13),
          decoration: BoxDecoration(color: context.c.danger.withValues(alpha: .12), borderRadius: BorderRadius.circular(16)),
          child: Row(children: [Icon(icon, color: context.c.danger, size: 21), const SizedBox(width: 10), Expanded(child: Text(text, style: TextStyle(color: context.c.danger, fontWeight: FontWeight.w600)))]),
        ),
      );
}
