import 'package:flutter/foundation.dart';

import '../demo/demo.dart';
import 'api.dart';

const appName = 'وميض للتوصيل', partnerName = 'وميض شركاء';

/// The shop's server; another one with `--dart-define=SERVER=https://…`.
/// In a browser it is the site the page came from.
final server = _given.isNotEmpty ? _given : kIsWeb ? Uri.base.origin : 'https://pos.azoclinic.duckdns.org';
const _given = String.fromEnvironment('SERVER');

/// A build that answers itself, to try the app with no server.
const demo = bool.fromEnvironment('DEMO');

Transport transport() => demo ? DemoServer() : HttpTransport(server);
