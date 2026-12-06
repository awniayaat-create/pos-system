import 'package:material_ui/material_ui.dart';

import '../models.dart';
import '../strings.dart';

/// Asks which options go with a dish. Null when the waiter cancels.
Future<List<Option>?> showOptionsSheet(BuildContext context, Product product, List<OptionGroup> groups, String Function(int) money) {
  return showModalBottomSheet<List<Option>>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (_) => _OptionsSheet(product: product, groups: groups, money: money),
  );
}

class _OptionsSheet extends StatefulWidget {
  const _OptionsSheet({required this.product, required this.groups, required this.money});
  final Product product;
  final List<OptionGroup> groups;
  final String Function(int) money;

  @override
  State<_OptionsSheet> createState() => _OptionsSheetState();
}

class _OptionsSheetState extends State<_OptionsSheet> {
  Set<int> _picked = {};

  @override
  Widget build(BuildContext context) {
    final ok = widget.groups.every((g) => g.satisfiedBy(_picked));
    final extra = widget.groups.expand((g) => g.options).where((o) => _picked.contains(o.id)).fold(0, (s, o) => s + o.price);
    return SafeArea(
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.85),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Text(widget.product.name, style: Theme.of(context).textTheme.titleLarge),
          ),
          Flexible(
            child: ListView(shrinkWrap: true, padding: const EdgeInsets.all(16), children: [
              for (final g in widget.groups) ...[
                Row(children: [
                  Text(g.name, style: Theme.of(context).textTheme.titleSmall),
                  const SizedBox(width: 8),
                  if (g.min > 0)
                    Text(tr('min_choices', {'n': g.min}),
                        style: TextStyle(fontSize: 12, color: g.satisfiedBy(_picked) ? Colors.black45 : Theme.of(context).colorScheme.error)),
                ]),
                const SizedBox(height: 8),
                Wrap(spacing: 8, runSpacing: 8, children: [
                  for (final o in g.options)
                    FilterChip(
                      label: Text(o.price > 0 ? '${o.name} +${widget.money(o.price)}' : o.name),
                      selected: _picked.contains(o.id),
                      onSelected: (_) => setState(() => _picked = g.toggle(_picked, o)),
                    ),
                ]),
                const SizedBox(height: 16),
              ],
            ]),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
            child: FilledButton(
              onPressed: ok
                  ? () => Navigator.pop(context, [for (final g in widget.groups) ...g.options.where((o) => _picked.contains(o.id))])
                  : null,
              style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52)),
              child: Text('${tr('done')} · ${widget.money(widget.product.price + extra)}'),
            ),
          ),
        ]),
      ),
    );
  }
}
