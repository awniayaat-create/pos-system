import 'package:material_ui/material_ui.dart';

import 'screens/floor.dart';
import 'screens/login.dart';
import 'session.dart';
import 'strings.dart';
import 'theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final session = await Session.load();
  runApp(WaiterApp(session: session));
}

class WaiterApp extends StatefulWidget {
  const WaiterApp({super.key, required this.session});
  final Session session;

  @override
  State<WaiterApp> createState() => _WaiterAppState();
}

class _WaiterAppState extends State<WaiterApp> {
  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: appLanguage,
      builder: (context, lang, _) => MaterialApp(
        title: tr('app'),
        debugShowCheckedModeBanner: false,
        theme: nuqtaTheme(),
        // Kurdish uses the Arabic material texts; the app's own texts come from strings.dart.
        locale: Locale(lang == 'ckb' ? 'ar' : lang),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: GlobalMaterialLocalizations.delegates,
        builder: (context, child) => Directionality(textDirection: lang == 'en' ? TextDirection.ltr : TextDirection.rtl, child: child!),
        home: widget.session.api == null
            ? LoginScreen(session: widget.session, onSignedIn: () => setState(() {}))
            : FloorScreen(session: widget.session, onSignedOut: () => setState(() {})),
      ),
    );
  }
}
