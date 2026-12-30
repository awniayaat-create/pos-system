import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'core/api.dart';
import 'core/config.dart';
import 'partner/app.dart';
import 'partner/state.dart';

/// The partners' app: drivers and restaurants, signed in as users of the system.
Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final prefs = await SharedPreferences.getInstance();
  runApp(PartnerApp(Work(Api(transport()), prefs)));
}
