import 'package:material_ui/material_ui.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import 'location_gate.dart';

class DishImage extends StatelessWidget {
  final MenuItem item;
  final double? height;
  const DishImage(this.item, {super.key, this.height});

  @override
  Widget build(BuildContext context) {
    final bg = Container(
      height: height,
      decoration: const BoxDecoration(gradient: RadialGradient(colors: [Color(0xFFFFF6E2), Color(0xFFF6E5BF)], radius: .9)),
    );
    if (item.image == null) {
      return Stack(fit: StackFit.passthrough, children: [bg, const Center(child: Icon(Icons.local_drink_outlined, size: 48, color: Brand.gold))]);
    }
    if (item.isPhoto) {
      return Image.network(item.image!, height: height, width: double.infinity, fit: BoxFit.cover,
          errorBuilder: (_, _, _) => bg);
    }
    return Stack(fit: StackFit.passthrough, children: [
      bg,
      Padding(
        padding: const EdgeInsets.all(10),
        child: Image.network(item.image!, fit: BoxFit.contain, errorBuilder: (_, _, _) => const SizedBox()),
      ),
    ]);
  }
}

class Price extends StatelessWidget {
  final double value;
  final bool from;
  final double size;
  const Price(this.value, {super.key, this.from = false, this.size = 17});

  @override
  Widget build(BuildContext context) {
    final l = AppScope.of(context).lang;
    return Text.rich(TextSpan(children: [
      if (from) TextSpan(text: '${tr('from', l)} ', style: const TextStyle(fontSize: 11, color: Brand.muted)),
      TextSpan(text: money(value), style: TextStyle(fontWeight: FontWeight.w800, fontSize: size, color: Brand.brown)),
      TextSpan(text: ' ${tr('aed', l)}', style: const TextStyle(fontSize: 11, color: Brand.muted)),
    ]));
  }
}

class DishCard extends StatelessWidget {
  final MenuItem item;
  const DishCard(this.item, {super.key});

  @override
  Widget build(BuildContext context) {
    final s = AppScope.of(context);
    final l = s.lang;
    return Material(
      color: Brand.card,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18), side: const BorderSide(color: Brand.line)),
      child: InkWell(
        onTap: () => DishScreen.open(context, item),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          AspectRatio(aspectRatio: 4 / 3, child: DishImage(item)),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(item.name.of(l), maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                Text(item.name.of(l == 'ar' ? 'en' : 'ar'), maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 11, color: Brand.muted)),
                if (onlyAtText(s, item) case final only?)
                  Text('📍 $only', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 11, color: Color(0xFF3C2E9B), fontWeight: FontWeight.w700)),
                const Spacer(),
                Row(children: [
                  Expanded(child: Price(item.displayPrice, from: item.hasOptions, size: 15)),
                  _AddButton(label: item.hasChoices ? tr('choose', l) : '+ ${tr('add', l)}', onTap: () => addToCart(context, item)),
                ]),
              ]),
            ),
          ),
        ]),
      ),
    );
  }
}

class _AddButton extends StatelessWidget {
  final String label;
  final VoidCallback onTap;
  const _AddButton({required this.label, required this.onTap});

  @override
  Widget build(BuildContext context) => Material(
        color: Brand.gold,
        shape: const StadiumBorder(),
        child: InkWell(
          customBorder: const StadiumBorder(),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
            child: Text(label, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)),
          ),
        ),
      );
}

/// Adds directly, or opens the dish page to pick the type / size and extra choices (rice, plates, extras).
Future<void> addToCart(BuildContext context, MenuItem item) async {
  final s = AppScope.read(context);
  if (!item.hasChoices) {
    s.add(item);
    _toast(context, tr('added', s.lang));
    return;
  }
  await DishScreen.open(context, item);
}

void _toast(BuildContext context, String msg) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(msg), duration: const Duration(milliseconds: 1200)));
}

/// A dish on its own page: photo, description, choices, how many, a note for the kitchen, and
/// drinks, salads and sweets to add with it.
class DishScreen extends StatefulWidget {
  final MenuItem item;
  final String lang;
  const DishScreen({super.key, required this.item, required this.lang});

  static Future<void> open(BuildContext context, MenuItem item) => Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => DishScreen(item: item, lang: AppScope.read(context).lang)));

  @override
  State<DishScreen> createState() => _DishScreenState();
}

class _DishScreenState extends State<DishScreen> {
  int qty = 1;
  final note = TextEditingController();

  @override
  void dispose() {
    note.dispose();
    super.dispose();
  }

  late ItemOption? selected = widget.item.options.isEmpty ? null : widget.item.options.first;
  final Map<int, Set<int>> picks = {}; // group id -> ticked addon ids
  final Map<int, int> counts = {}; // addon id -> how many (plates, extra chutney)
  int? missing; // group id flagged when the customer skipped a required choice

  @override
  void initState() {
    super.initState();
    // a required counter starts at 1 (one plate)
    for (final g in widget.item.addonGroups) {
      if (g.isCounter && g.required && g.addons.isNotEmpty) counts[g.addons.first.id] = 1;
    }
  }

  int groupCount(AddonGroup g) => g.addons.fold(0, (t, a) => t + (counts[a.id] ?? 0));

  /// Most a counter may reach: the group max, lowered by a picked choice that caps the plates (the lamb cut).
  int cap(AddonGroup g) {
    if (!g.isCounter) return 10;
    var m = g.maxQty;
    for (final o in widget.item.addonGroups) {
      for (final a in o.addons) {
        if (a.maxPlates != null && (picks[o.id]?.contains(a.id) ?? false) && a.maxPlates! < m) m = a.maxPlates!;
      }
    }
    return m < 1 ? 1 : m;
  }

  /// After the cut changes, bring plate counts down to the new cap.
  void clampCounters() {
    for (final g in widget.item.addonGroups.where((g) => g.isCounter)) {
      var over = groupCount(g) - cap(g);
      for (final a in g.addons.reversed) {
        if (over <= 0) break;
        final n = counts[a.id] ?? 0;
        final cut = n < over ? n : over;
        counts[a.id] = n - cut;
        over -= cut;
      }
    }
  }

  bool picked(AddonGroup g) => (picks[g.id]?.isNotEmpty ?? false) || groupCount(g) > 0;

  // a counted addon repeats once per count, so the server gets its id that many times
  List<Addon> get chosen => [
        for (final g in widget.item.addonGroups)
          for (final a in g.addons)
            if (g.counted(a)) ...List.filled(counts[a.id] ?? 0, a) else if (picks[g.id]?.contains(a.id) ?? false) a,
      ];

  void step(AddonGroup g, Addon a, int by) => setState(() {
        final now = counts[a.id] ?? 0;
        final others = groupCount(g) - now;
        final top = g.isCounter ? cap(g) - others : 10;
        final floor = g.isCounter && g.required && others == 0 ? 1 : 0;
        counts[a.id] = (now + by).clamp(floor, top < floor ? floor : top);
        if (missing == g.id && picked(g)) missing = null;
      });

  double get unit => (selected?.price ?? widget.item.price ?? 0) + chosen.fold(0.0, (t, a) => t + a.price);
  double get total => unit * qty;

  void toggle(AddonGroup g, Addon a) => setState(() {
        final set = picks.putIfAbsent(g.id, () => <int>{});
        if (g.multiple) {
          set.contains(a.id) ? set.remove(a.id) : set.add(a.id);
        } else if (set.contains(a.id)) {
          if (!g.required) set.clear(); // an optional single choice can be cleared
        } else {
          set
            ..clear()
            ..add(a.id);
        }
        if (missing == g.id && set.isNotEmpty) missing = null;
        clampCounters();
      });

  void confirm() {
    for (final g in widget.item.addonGroups) {
      if (g.required && !picked(g)) {
        setState(() => missing = g.id);
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('${tr('pick_required', widget.lang)}: ${g.name.of(widget.lang)}')));
        return;
      }
    }
    final s = AppScope.read(context);
    s.add(widget.item, selected, chosen, qty, note.text.trim().replaceAll(RegExp(r'\s+'), ' '));
    final messenger = ScaffoldMessenger.of(context);
    Navigator.pop(context);
    messenger
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(tr('added', widget.lang)), duration: const Duration(milliseconds: 1200)));
  }

  Widget _qtyRow() {
    final l = widget.lang;
    Widget btn(IconData icon, VoidCallback? on) => IconButton.filledTonal(
          onPressed: on,
          icon: Icon(icon),
          style: IconButton.styleFrom(backgroundColor: Brand.sand, foregroundColor: Brand.brown, minimumSize: const Size(44, 44)),
        );
    return Padding(
      padding: const EdgeInsets.only(top: 18),
      child: Row(children: [
        Expanded(child: Text(tr('quantity', l), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: Brand.brown))),
        btn(Icons.remove, qty > 1 ? () => setState(() => qty--) : null),
        SizedBox(width: 44, child: Text('$qty', textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 20))),
        btn(Icons.add, qty < 50 ? () => setState(() => qty++) : null),
      ]),
    );
  }

  Widget _noteField() {
    final l = widget.lang;
    return Padding(
      padding: const EdgeInsets.only(top: 18),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text(tr('dish_note', l), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: Brand.brown)),
        const SizedBox(height: 8),
        TextField(
          controller: note,
          maxLength: 200,
          minLines: 2,
          maxLines: 4,
          textInputAction: TextInputAction.done,
          decoration: InputDecoration(hintText: tr('dish_note_hint', l), filled: true, fillColor: Colors.white),
        ),
      ]),
    );
  }

  /// "Add to your order": drinks, salads, sweets; one tap adds one to the cart.
  Widget _suggestions(AppState s) {
    final l = widget.lang;
    final list = s.suggestionsFor(widget.item);
    if (list.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(top: 14),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Text(tr('goes_well', l), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: Brand.brown)),
        const SizedBox(height: 10),
        SizedBox(
          height: 186,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            itemCount: list.length,
            separatorBuilder: (_, _) => const SizedBox(width: 10),
            itemBuilder: (_, i) {
              final it = list[i];
              final n = s.inCart(it);
              return Container(
                width: 128,
                decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(16), border: Border.all(color: n > 0 ? Brand.gold : Brand.line, width: 1.4)),
                clipBehavior: Clip.antiAlias,
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  SizedBox(height: 84, child: DishImage(it, height: 84)),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(8, 6, 8, 0),
                    child: Text(it.name.of(l), maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13, height: 1.25)),
                  ),
                  const Spacer(),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(8, 0, 6, 6),
                    child: Row(children: [
                      Expanded(child: Price(it.price ?? 0, size: 13)),
                      if (n > 0)
                        Padding(padding: const EdgeInsetsDirectional.only(end: 4), child: Text('×$n', style: const TextStyle(fontWeight: FontWeight.w800, color: Brand.gold2))),
                      IconButton.filled(
                        tooltip: tr('add', l),
                        onPressed: () => s.add(it),
                        icon: const Icon(Icons.add, size: 18),
                        style: IconButton.styleFrom(backgroundColor: Brand.brown, foregroundColor: Colors.white, minimumSize: const Size(32, 32), padding: EdgeInsets.zero),
                      ),
                    ]),
                  ),
                ]),
              );
            },
          ),
        ),
      ]),
    );
  }

  Widget _head(String title, bool required, {bool flagged = false}) => Padding(
        padding: const EdgeInsets.only(top: 14, bottom: 8),
        child: Row(children: [
          Expanded(child: Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: Brand.brown))),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
            decoration: BoxDecoration(
              color: flagged ? const Color(0xFFB23A2A) : (required ? Brand.brown : Brand.sand),
              borderRadius: BorderRadius.circular(99),
            ),
            child: Text(tr(required ? 'required' : 'optional', widget.lang),
                style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: required || flagged ? Colors.white : Brand.muted)),
          ),
        ]),
      );

  /// A small picture beside a choice (rice type, salad, yogurt...).
  Widget _thumb(String? url) => url == null
      ? const SizedBox()
      : Padding(
          padding: const EdgeInsetsDirectional.only(end: 12),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(12),
            child: Container(
              width: 58,
              height: 58,
              decoration: const BoxDecoration(gradient: RadialGradient(colors: [Color(0xFFFFF6E2), Color(0xFFF6E5BF)], radius: .9)),
              padding: const EdgeInsets.all(3),
              child: Image.network(url, fit: BoxFit.contain, errorBuilder: (_, _, _) => const SizedBox()),
            ),
          ),
        );

  Widget _choice({required bool on, required bool square, required String label, required double price, required bool plus, required VoidCallback onTap, String? image}) =>
      Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Material(
          color: on ? const Color(0xFFFFF8EA) : Colors.white,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(14),
            side: BorderSide(color: on ? Brand.gold : Brand.line, width: 1.5),
          ),
          child: InkWell(
            borderRadius: BorderRadius.circular(14),
            onTap: onTap,
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: image == null ? 14 : 10, vertical: image == null ? 11 : 8),
              child: Row(children: [
                _thumb(image),
                Expanded(child: Text(label, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15))),
                if (!plus) Price(price) else if (price > 0) Text('+${money(price)} ${tr('aed', widget.lang)}', style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.brown)),
                const SizedBox(width: 10),
                Icon(
                  square ? (on ? Icons.check_box : Icons.check_box_outline_blank) : (on ? Icons.check_circle : Icons.radio_button_off),
                  color: on ? Brand.red : Brand.muted,
                  size: 26,
                ),
              ]),
            ),
          ),
        ),
      );

  /// Number of plates as picture choices; only the counts the chosen cut allows.
  Widget _plates(AddonGroup g) {
    final l = widget.lang;
    final a = g.addons.first;
    final n = counts[a.id] ?? 0;
    String label(int k) => k == 1 ? tr('plate_1', l) : k == 2 ? tr('plate_2', l) : tr('plates_n', l).replaceAll('{n}', '$k');
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: LayoutBuilder(builder: (context, box) {
        final w = (box.maxWidth - 16) / 3;
        return Wrap(spacing: 8, runSpacing: 8, children: [
          for (var k = 1; k <= cap(g); k++)
            SizedBox(
              width: w,
              child: Material(
                color: k == n ? const Color(0xFFFFF8EA) : Colors.white,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(14),
                  side: BorderSide(color: k == n ? Brand.gold : Brand.line, width: k == n ? 2 : 1.5),
                ),
                clipBehavior: Clip.antiAlias,
                child: InkWell(
                  onTap: () => setState(() {
                    counts[a.id] = k;
                    if (missing == g.id) missing = null;
                  }),
                  child: Padding(
                    padding: const EdgeInsets.all(5),
                    child: Column(children: [
                      ClipRRect(
                        borderRadius: BorderRadius.circular(10),
                        child: AspectRatio(
                          aspectRatio: 4 / 3,
                          child: Image.network(g.countImages[k - 1], fit: BoxFit.cover, errorBuilder: (_, _, _) => const SizedBox()),
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(label(k), style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: k == n ? Brand.brown : null)),
                    ]),
                  ),
                ),
              ),
            ),
        ]);
      }),
    );
  }

  Widget _counter(AddonGroup g, Addon a) {
    final n = counts[a.id] ?? 0;
    final l = widget.lang;
    final others = groupCount(g) - n;
    final canDown = n > (g.isCounter && g.required && others == 0 ? 1 : 0);
    final canUp = g.isCounter ? groupCount(g) < cap(g) : n < 10;
    Widget btn(IconData icon, bool enabled, int by) => IconButton.filledTonal(
          onPressed: enabled ? () => step(g, a, by) : null,
          icon: Icon(icon, size: 20),
          style: IconButton.styleFrom(backgroundColor: Brand.sand, foregroundColor: Brand.brown, minimumSize: const Size(38, 38)),
        );
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
        decoration: BoxDecoration(
          color: n > 0 ? const Color(0xFFFFF8EA) : Colors.white,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: n > 0 ? Brand.gold : Brand.line, width: 1.5),
        ),
        child: Row(children: [
          _thumb(a.image),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              if (!(g.isCounter && g.addons.length == 1)) Text(a.name.of(l), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
              if (g.isCounter)
                Text('${tr('max', l)} ${cap(g)}', style: const TextStyle(color: Brand.muted, fontSize: 12))
              else if (a.price > 0)
                Text('+${money(a.price)} ${tr('aed', l)}', style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.brown)),
            ]),
          ),
          btn(Icons.remove, canDown, -1),
          SizedBox(width: 36, child: Text('$n', textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18))),
          btn(Icons.add, canUp, 1),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = AppScope.of(context);
    final l = widget.lang;
    final item = widget.item;
    final top = MediaQuery.of(context).padding.top;
    return Scaffold(
      backgroundColor: Brand.cream,
      body: CustomScrollView(slivers: [
        SliverAppBar(
          pinned: true,
          expandedHeight: 250,
          backgroundColor: Brand.cream,
          surfaceTintColor: Colors.transparent,
          automaticallyImplyLeading: false,
          leading: Padding(
            padding: const EdgeInsets.all(6),
            child: IconButton.filled(
              tooltip: tr('close', l),
              onPressed: () => Navigator.pop(context),
              icon: const Icon(Icons.close),
              style: IconButton.styleFrom(backgroundColor: Colors.white, foregroundColor: Brand.brown, elevation: 2),
            ),
          ),
          flexibleSpace: FlexibleSpaceBar(background: Padding(padding: EdgeInsets.only(top: top), child: DishImage(item, height: 250))),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 16, 20, 24),
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Text(item.name.of(l), style: Theme.of(context).textTheme.headlineMedium),
              if (!item.description.isEmpty)
                Padding(padding: const EdgeInsets.only(top: 6), child: Text(item.description.of(l), style: const TextStyle(color: Brand.muted, height: 1.6))),
              if (item.options.isNotEmpty) ...[
                _head(tr('choose_one', l), true),
                for (final o in item.options)
                  _choice(on: o == selected, square: false, label: o.name.of(l), price: o.price, plus: false, image: o.image, onTap: () => setState(() => selected = o)),
              ],
              for (final g in item.addonGroups) ...[
                _head(g.name.of(l), g.required, flagged: missing == g.id),
                if (g.pictured)
                  _plates(g)
                else
                for (final a in g.addons)
                  if (g.counted(a))
                    _counter(g, a)
                  else
                    _choice(
                      on: picks[g.id]?.contains(a.id) ?? false,
                      square: g.multiple,
                      label: a.name.of(l),
                      price: a.price,
                      plus: true,
                      image: a.image,
                      onTap: () => toggle(g, a),
                    ),
              ],
              _qtyRow(),
              _noteField(),
              _suggestions(s),
            ]),
          ),
        ),
      ]),
      bottomNavigationBar: SafeArea(
        child: Container(
          padding: const EdgeInsets.fromLTRB(20, 10, 20, 12),
          decoration: const BoxDecoration(color: Brand.card, border: Border(top: BorderSide(color: Brand.line))),
          child: FilledButton(
            onPressed: item.price == null && item.options.isEmpty ? null : confirm,
            style: FilledButton.styleFrom(minimumSize: const Size(0, 52)),
            child: Text('+ ${tr('add', l)} · ${money(total)} ${tr('aed', l)}'),
          ),
        ),
      ),
    );
  }
}

class SectionTitle extends StatelessWidget {
  final String text;
  final Widget? trailing;
  const SectionTitle(this.text, {super.key, this.trailing});

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(16, 24, 16, 12),
        child: Row(children: [
          Expanded(child: Text(text, style: Theme.of(context).textTheme.headlineMedium)),
          if (trailing != null) trailing!,
        ]),
      );
}

/// Chips to pick the branch; dishes the picked branch does not make are hidden.
/// Bar on the home and menu pages: where we deliver and which branch serves it. Tap to change.
class BranchPicker extends StatelessWidget {
  const BranchPicker({super.key});

  @override
  Widget build(BuildContext context) {
    final s = AppScope.of(context);
    final l = s.lang;
    final pickup = s.place?.kind == 'pickup';
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
      child: Material(
        color: Brand.card,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: const BorderSide(color: Brand.line)),
        child: InkWell(
          key: const Key('location-bar'),
          borderRadius: BorderRadius.circular(14),
          onTap: () => LocationGate.open(context),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            child: Row(children: [
              Icon(pickup ? Icons.storefront : Icons.location_on, color: Brand.gold2),
              const SizedBox(width: 8),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                  Text(tr(pickup ? 'pickup_from' : 'deliver_to', l), maxLines: 1, style: const TextStyle(fontSize: 12, color: Brand.muted, height: 1.4)),
                  const SizedBox(height: 2),
                  Text(s.placeLabel(l), maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800, color: Brand.brown, height: 1.4)),
                ]),
              ),
              const SizedBox(width: 8),
              // its own box, so a long address never runs under it
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(color: const Color(0xFFFFF8EA), borderRadius: BorderRadius.circular(999), border: Border.all(color: Brand.line)),
                child: Text(tr('change', l), maxLines: 1, softWrap: false, style: const TextStyle(color: Brand.gold2, fontWeight: FontWeight.w700, fontSize: 13)),
              ),
            ]),
          ),
        ),
      ),
    );
  }
}

/// "Only at Al Danah" under a dish that one branch makes.
String? onlyAtText(AppState s, MenuItem item) {
  if (item.branchIds.isEmpty) return null;
  final names = s.branches.where((b) => item.branchIds.contains(b.id)).map((b) => b.name.of(s.lang)).join(' / ');
  return names.isEmpty ? null : tr('only_at', s.lang).replaceAll(':b', names);
}
