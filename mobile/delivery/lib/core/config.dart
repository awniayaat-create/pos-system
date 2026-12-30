import '../demo/demo.dart';
import 'api.dart';

const appName = 'وميض للتوصيل', partnerName = 'وميض شركاء';

/// The shop's server; another one with `--dart-define=SERVER=https://…`.
const server = String.fromEnvironment('SERVER', defaultValue: 'https://pos.azoclinic.duckdns.org');

/// A build that answers itself, to try the app with no server.
const demo = bool.fromEnvironment('DEMO');

Transport transport() => demo ? DemoServer() : HttpTransport(server);
