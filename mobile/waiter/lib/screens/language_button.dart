import 'package:material_ui/material_ui.dart';

import '../session.dart';
import '../strings.dart';

class LanguageButton extends StatelessWidget {
  const LanguageButton({super.key, required this.session});
  final Session session;

  @override
  Widget build(BuildContext context) {
    return PopupMenuButton<String>(
      tooltip: tr('language'),
      icon: const Icon(Icons.translate),
      onSelected: session.setLanguage,
      itemBuilder: (_) => [
        for (final e in languages.entries) CheckedPopupMenuItem(value: e.key, checked: appLanguage.value == e.key, child: Text(e.value)),
      ],
    );
  }
}
