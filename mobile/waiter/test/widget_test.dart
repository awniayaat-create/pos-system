import 'package:flutter_test/flutter_test.dart';
import 'package:nuqta_waiter/main.dart';
import 'package:nuqta_waiter/session.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  testWidgets('a new phone opens on the sign-in screen in Arabic', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final session = await Session.load();
    await tester.pumpWidget(WaiterApp(session: session));
    await tester.pumpAndSettle();
    expect(find.text('نقطة - النادل'), findsWidgets);
    expect(find.text('دخول'), findsOneWidget);
  });
}
