import 'dart:async';

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../core/api.dart';
import '../core/brand.dart';
import '../core/theme.dart';
import '../core/widgets.dart';
import 'home.dart';
import 'state.dart';

/// Asks to sign in when something needs an account. True once there is one.
Future<bool> needAccount(BuildContext context) async {
  if (context.readShop.signedIn) return true;
  return await go<bool>(context, const AuthPage()) ?? false;
}

/// ٠٧٧ or 077: both are typed. Letters and spaces go.
String latinDigits(String s) => String.fromCharCodes([
      for (final u in s.runes)
        if (u >= 0x660 && u <= 0x669) u - 0x660 + 48 else if (u >= 0x6F0 && u <= 0x6F9) u - 0x6F0 + 48 else u,
    ]).replaceAll(RegExp(r'[^0-9+]'), '');

class AuthPage extends StatefulWidget {
  const AuthPage({super.key});
  @override
  State<AuthPage> createState() => _AuthPageState();
}

class _AuthPageState extends State<AuthPage> {
  String _how = 'login';
  final _name = TextEditingController(), _phone = TextEditingController(), _password = TextEditingController(), _code = TextEditingController(), _invite = TextEditingController();
  bool _busy = false, _hidden = true, _codeStep = false;
  int _wait = 0;
  Timer? _timer;
  ApiError? _error;

  @override
  void dispose() {
    _timer?.cancel();
    for (final t in [_name, _phone, _password, _code, _invite]) {
      t.dispose();
    }
    super.dispose();
  }

  Future<void> _sendCode() async {
    final answer = await context.readShop.api.post('market/auth/code', {'phone': latinDigits(_phone.text)});
    if (answer['required'] != true) return;
    setState(() {
      _codeStep = true;
      _wait = 60;
    });
    _timer?.cancel();
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (_wait <= 1) t.cancel();
      if (mounted) setState(() => _wait--);
    });
  }

  Future<void> _go() async {
    if (_busy) return;
    final shop = context.readShop;
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      if (_how != 'login' && !_codeStep) {
        await _sendCode();
        if (_codeStep) return; // the boxes for the code are showing now
      }
      await shop.signIn(_how, {
        'phone': latinDigits(_phone.text),
        'password': _password.text,
        if (_how == 'register') 'name': _name.text.trim(),
        if (_how == 'register' && _invite.text.trim().isNotEmpty) 'invite': _invite.text.trim(),
        if (_how != 'login') 'code': _code.text.isEmpty ? null : _code.text,
      });
      TextInput.finishAutofillContext();
      if (mounted) Navigator.pop(context, true);
    } on ApiError catch (e) {
      HapticFeedback.mediumImpact();
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _switch(String how) => setState(() {
        _how = how;
        _codeStep = false;
        _code.clear();
        _error = null;
      });

  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final (title, text, button) = switch (_how) {
      'register' => ('حساب جديد', 'دقيقة وحدة ويصير طلبك بالطريق.', 'سوي الحساب'),
      'reset' => ('كلمة سر جديدة', 'نرسلك رمز على رقمك حتى نتأكد إنه أنت.', 'غير كلمة السر'),
      _ => ('هلا بيك', 'سجل دخولك حتى نعرف وين نوصل الطلب.', 'دخول'),
    };
    final phoneBad = _error?.reason == 'phone', passBad = _error?.reason == 'password', codeBad = _error?.reason == 'code', nameBad = _error?.reason == 'name', inviteBad = _error?.reason == 'invite';
    return Scaffold(
      body: AnnotatedRegion(
        value: SystemUiOverlayStyle.light,
        child: ListView(padding: EdgeInsets.zero, children: [
          ClipPath(
            clipper: const Sweep(depth: 30),
            child: Container(
              height: 212 + MediaQuery.paddingOf(context).top,
              color: c.wall,
              padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top),
              child: Stack(children: [
                const Center(child: WameedMark(size: 116)),
                PositionedDirectional(top: 8, start: 14, child: RoundButton(Icons.close_rounded, label: 'إغلاق', background: Colors.white24, color: Colors.white, onTap: () => Navigator.pop(context, false))),
              ]),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(24, 24, 24, 32),
            child: AutofillGroup(
              child: AnimatedSize(
                duration: const Duration(milliseconds: 260),
                curve: Curves.easeOutCubic,
                alignment: Alignment.topCenter,
                child: _codeStep
                    ? Column(key: const ValueKey('code'), crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                        const Text('اكتب الرمز', style: TextStyle(fontSize: 26, fontWeight: FontWeight.w700)),
                        Text('أرسلنا رمز من 6 أرقام إلى ${_phone.text}', style: TextStyle(color: c.muted)),
                        const SizedBox(height: 24),
                        CodeBoxes(controller: _code, bad: codeBad, onDone: _go),
                        if (_error != null) _Problem(_error!.message),
                        const SizedBox(height: 22),
                        MainButton('تأكيد', busy: _busy, onTap: _go),
                        const SizedBox(height: 8),
                        TextButton(onPressed: _wait > 0 || _busy ? null : () => _sendCode().catchError((Object e) => context.mounted ? toast(context, '$e', bad: true) : null), child: Text(_wait > 0 ? 'أرسل الرمز مرة ثانية بعد $_wait ثانية' : 'أرسل الرمز مرة ثانية')),
                        TextButton(onPressed: () => setState(() => _codeStep = false), child: const Text('تغيير الرقم')),
                      ])
                    : Column(key: ValueKey(_how), crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                        Text(title, style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w700)),
                        Text(text, style: TextStyle(color: c.muted)),
                        const SizedBox(height: 22),
                        if (_how == 'register') ...[
                          TextField(controller: _name, textInputAction: TextInputAction.next, autofillHints: const [AutofillHints.name], decoration: InputDecoration(labelText: 'الاسم', prefixIcon: const Icon(Icons.person_outline_rounded), errorText: nameBad ? _error!.message : null)),
                          const SizedBox(height: 14),
                        ],
                        TextField(
                          controller: _phone,
                          keyboardType: TextInputType.phone,
                          textInputAction: TextInputAction.next,
                          autofillHints: const [AutofillHints.telephoneNumber],
                          decoration: InputDecoration(labelText: 'رقم الموبايل', hintText: '07xx xxx xxxx', prefixIcon: const Icon(Icons.phone_iphone_rounded), errorText: phoneBad ? _error!.message : null),
                        ),
                        const SizedBox(height: 14),
                        TextField(
                          controller: _password,
                          obscureText: _hidden,
                          autofillHints: [_how == 'login' ? AutofillHints.password : AutofillHints.newPassword],
                          onSubmitted: (_) => _go(),
                          decoration: InputDecoration(
                            labelText: _how == 'reset' ? 'كلمة السر الجديدة' : 'كلمة السر',
                            helperText: _how == 'login' ? null : '6 حروف أو أرقام على الأقل',
                            prefixIcon: const Icon(Icons.lock_outline_rounded),
                            errorText: passBad ? _error!.message : null,
                            suffixIcon: IconButton(tooltip: _hidden ? 'أظهر كلمة السر' : 'أخفي كلمة السر', icon: Icon(_hidden ? Icons.visibility_outlined : Icons.visibility_off_outlined), onPressed: () => setState(() => _hidden = !_hidden)),
                          ),
                        ),
                        if (_how == 'register' && context.shop.services.contains('invite')) ...[
                          const SizedBox(height: 14),
                          TextField(controller: _invite, textCapitalization: TextCapitalization.characters, maxLength: 12, onSubmitted: (_) => _go(), decoration: InputDecoration(labelText: 'رمز دعوة من صديق (إذا عندك)', counterText: '', prefixIcon: const Icon(Icons.card_giftcard_rounded), errorText: inviteBad ? _error!.message : null)),
                        ],
                        if (_how == 'login') Align(alignment: AlignmentDirectional.centerEnd, child: TextButton(onPressed: () => _switch('reset'), child: const Text('نسيت كلمة السر؟'))) else const SizedBox(height: 18),
                        if (_error != null && !phoneBad && !passBad && !nameBad && !inviteBad) _Problem(_error!.message),
                        const SizedBox(height: 6),
                        MainButton(button, busy: _busy, onTap: _go),
                        const SizedBox(height: 14),
                        Row(mainAxisAlignment: MainAxisAlignment.center, children: [
                          Text(_how == 'login' ? 'ما عندك حساب؟' : 'عندك حساب؟', style: TextStyle(color: c.muted)),
                          TextButton(onPressed: () => _switch(_how == 'login' ? 'register' : 'login'), child: Text(_how == 'login' ? 'سوي حساب' : 'سجل دخول')),
                        ]),
                      ]),
              ),
            ),
          ),
        ]),
      ),
    );
  }
}

class _Problem extends StatelessWidget {
  const _Problem(this.text);
  final String text;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: 12),
        child: Row(children: [Icon(Icons.error_outline_rounded, color: context.c.danger, size: 20), const SizedBox(width: 8), Expanded(child: Text(text, style: TextStyle(color: context.c.danger, fontWeight: FontWeight.w600)))]),
      );
}

/// Six boxes over one field, so the phone can fill the code from the message.
class CodeBoxes extends StatefulWidget {
  const CodeBoxes({super.key, required this.controller, required this.onDone, this.bad = false});
  final TextEditingController controller;
  final VoidCallback onDone;
  final bool bad;
  @override
  State<CodeBoxes> createState() => _CodeBoxesState();
}

class _CodeBoxesState extends State<CodeBoxes> {
  @override
  Widget build(BuildContext context) {
    final c = context.c;
    final text = widget.controller.text;
    return Directionality(
      textDirection: TextDirection.ltr,
      child: Stack(children: [
        Row(children: [
          for (var i = 0; i < 6; i++) ...[
            if (i > 0) const SizedBox(width: 8),
            Expanded(
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 160),
                height: 60,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: c.surface, borderRadius: BorderRadius.circular(16), border: Border.all(color: widget.bad ? c.danger : i == text.length ? c.brand : c.line, width: i == text.length ? 2 : 1)),
                child: Rolling(i < text.length ? text[i] : '', style: const TextStyle(fontSize: 24, fontWeight: FontWeight.w700)),
              ),
            ),
          ],
        ]),
        Positioned.fill(
          child: Opacity(
            opacity: 0,
            child: TextField(
              controller: widget.controller,
              autofocus: true,
              keyboardType: TextInputType.number,
              autofillHints: const [AutofillHints.oneTimeCode],
              inputFormatters: [TextInputFormatter.withFunction((_, v) {
                final digits = latinDigits(v.text).replaceAll('+', '');
                final cut = digits.length > 6 ? digits.substring(0, 6) : digits;
                return TextEditingValue(text: cut, selection: TextSelection.collapsed(offset: cut.length));
              })],
              onChanged: (v) {
                setState(() {});
                if (v.length == 6) widget.onDone();
              },
            ),
          ),
        ),
      ]),
    );
  }
}
