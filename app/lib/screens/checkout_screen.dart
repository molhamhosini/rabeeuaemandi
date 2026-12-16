import 'package:google_maps_flutter/google_maps_flutter.dart' show LatLng;
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../app_state.dart';
import '../models.dart';
import '../strings.dart';
import '../theme.dart';
import 'location_picker.dart';
import 'order_screen.dart';

class CheckoutScreen extends StatefulWidget {
  const CheckoutScreen({super.key});

  @override
  State<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends State<CheckoutScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _phone = TextEditingController();
  final _address = TextEditingController();
  final _notes = TextEditingController();
  int? _branch;
  String _fulfillment = 'delivery';
  String? _payment;
  bool _later = false;
  /// Wanted time as Abu Dhabi wall-clock time (UTC+4, no daylight saving).
  DateTime? _at;
  bool _busy = false;
  String? _error;
  bool _usePoints = false;

  /// First-order discount, points to spend and what they are worth, and the total to pay.
  ({double discount, int points, double pointsValue, double cashFee, double delivery, double total}) _sums(AppState s) {
    final lo = s.config.loyalty;
    final c = s.customer;
    final discount = lo.firstDiscount(s.subtotal, c?.firstOrder ?? false);
    final (pts, value) = _usePoints && c != null ? lo.redeem(c.points, s.subtotal - discount) : (0, 0.0);
    final fee = _payment == 'cash' ? s.config.cashFee : 0.0;
    final del = _delivery(s).fee;
    return (discount: discount, points: pts, pointsValue: value, cashFee: fee, delivery: del, total: s.subtotal - discount - value + fee + del);
  }

  /// Mirrors the server's DeliveryService: the area's fee (far areas cost more), else the branch fee;
  /// free with a dish marked free delivery, or with enough meals. [left] = meals still needed.
  ({double fee, double base, bool free, int left}) _delivery(AppState s) {
    final cfg = s.config;
    final branch = s.branches.where((b) => b.id == _branch).firstOrNull;
    final area = _usesArea(s) ? s.areas.where((a) => a.id == _area).firstOrNull : null;
    final base = area?.fee ?? branch?.deliveryFee ?? 0;
    final meals = s.cart.where((x) => !cfg.sideCategories.contains(x.item.categoryId)).fold<int>(0, (n, x) => n + x.qty);
    final free = s.cart.any((x) => x.item.freeDelivery) || (cfg.freeMeals > 0 && meals >= cfg.freeMeals);
    final left = cfg.freeMeals > 0 && !free ? cfg.freeMeals - meals : 0;
    return (fee: _fulfillment != 'delivery' || free ? 0 : base, base: base, free: free, left: left);
  }

  /// Far areas cost more, so a map pin alone can't tell the fee: then the customer also picks the area.
  bool _feesVary(AppState s) => s.branches.any((b) => b.areas.any((a) => a.fee != b.deliveryFee));
  bool _usesArea(AppState s) => _placeBy == 'area' || _feesVary(s);

  Widget _savingsCard(AppState s, String l) {
    final lo = s.config.loyalty;
    final c = s.customer;
    if (c == null || (!lo.pointsOn && !lo.firstOn)) return const SizedBox.shrink();
    final sum = _sums(s);
    final (canPts, canValue) = lo.redeem(c.points, s.subtotal - sum.discount);
    return _Card(title: tr('savings', l), children: [
      if (lo.firstOn && c.firstOrder)
        Container(
          margin: const EdgeInsets.only(bottom: 8),
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(color: const Color(0xFFFFF3D9), borderRadius: BorderRadius.circular(12)),
          child: Text(
            sum.discount > 0
                ? '${tr('first_order_on', l)} ${lo.firstLabel(tr('aed', l))}'
                : '${tr('first_order_min', l)} ${money(lo.firstMin)} ${tr('aed', l)}',
            style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.brown),
          ),
        ),
      if (lo.pointsOn) ...[
        SwitchListTile(
          contentPadding: EdgeInsets.zero,
          value: _usePoints && canPts > 0,
          onChanged: canPts > 0 ? (v) => setState(() => _usePoints = v) : null,
          title: Text('${tr('use_points', l)} (${c.points} ${tr('points', l)})', style: const TextStyle(fontWeight: FontWeight.w700)),
          subtitle: Text(canPts > 0
              ? '${tr('points_worth', l)} ${money(canValue)} ${tr('aed', l)}'
              : '${tr('points_min', l)} ${lo.minRedeem} ${tr('points', l)}'),
        ),
      ],
    ]);
  }

  /// The whole order before paying: each dish with its choices and note, then the sums.
  Widget _summaryCard(AppState s, String l) {
    final lo = s.config.loyalty;
    final sum = _sums(s);
    final aed = tr('aed', l);
    Widget row(String a, String b, {bool bold = false, Color? color}) => Padding(
          padding: const EdgeInsets.symmetric(vertical: 3),
          child: Row(children: [
            Expanded(child: Text(a, style: TextStyle(fontWeight: bold ? FontWeight.w800 : FontWeight.w500, fontSize: bold ? 16 : null))),
            Text(b, style: TextStyle(fontWeight: FontWeight.w800, color: color, fontSize: bold ? 16 : null)),
          ]),
        );
    return _Card(title: tr('order_summary', l), children: [
      for (final x in s.cart)
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
              decoration: BoxDecoration(color: const Color(0xFFF4ECDD), borderRadius: BorderRadius.circular(8)),
              child: Text('${x.qty}×', style: const TextStyle(fontWeight: FontWeight.w800, color: Brand.brown)),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(x.option != null ? '${x.item.name.of(l)} - ${x.option!.name.of(l)}' : x.item.name.of(l), style: const TextStyle(fontWeight: FontWeight.w700)),
                if (x.addonsLabel(l).isNotEmpty) Text(x.addonsLabel(l), style: const TextStyle(color: Brand.gold2, fontSize: 13)),
                if (x.note.isNotEmpty) Text('${tr('note', l)}: ${x.note}', style: const TextStyle(color: Colors.black54, fontSize: 13)),
              ]),
            ),
            const SizedBox(width: 8),
            Text('${money(x.total)} $aed', style: const TextStyle(fontWeight: FontWeight.w700)),
          ]),
        ),
      const Divider(),
      row(tr('subtotal', l), '${money(s.subtotal)} $aed'),
      if (sum.discount > 0) row(tr('first_discount', l), '- ${money(sum.discount)} $aed', color: Brand.red),
      if (sum.pointsValue > 0) row('${tr('points_used', l)} (${sum.points})', '- ${money(sum.pointsValue)} $aed', color: Brand.red),
      if (_fulfillment == 'delivery')
        row(tr('delivery_fee', l), sum.delivery > 0 ? '+ ${money(sum.delivery)} $aed' : tr('free', l), color: sum.delivery > 0 ? null : const Color(0xFF2E7D32)),
      if (sum.cashFee > 0) row(tr('cash_fee', l), '+ ${money(sum.cashFee)} $aed'),
      const Divider(),
      row(tr('total', l), '${money(sum.total)} $aed', bold: true),
      if (s.customer != null && lo.pointsOn && lo.earnFor(sum.total) > 0)
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Text('${tr('points_earn', l)} ${lo.earnFor(sum.total)} ${tr('points', l)}', style: const TextStyle(color: Brand.gold2, fontWeight: FontWeight.w700)),
        ),
    ]);
  }
  /// Map pin for delivery (lat, lng).
  (double, double)? _pin;
  /// Delivery area picked from the list (decides the branch).
  int? _area;
  /// 'map' or 'area': how the customer tells us where to deliver.
  String _placeBy = 'map';
  /// Saved name/phone and address show as cards; "Change" opens the boxes.
  bool _editContact = true;
  bool _editAddress = true;

  @override
  void initState() {
    super.initState();
    // fill in what the account already knows
    final st = AppScope.read(context);
    final c = st.customer;
    if (c != null) {
      _name.text = c.name ?? '';
      _phone.text = c.phone;
      _address.text = c.address ?? '';
      _pin = c.location;
      _area = c.areaId;
      if (_pin == null && _area != null) _placeBy = 'area';
      _editContact = _name.text.trim().isEmpty || _phone.text.trim().isEmpty;
      _editAddress = _address.text.trim().isEmpty;
    }
    // what they chose after the splash wins: it is what the menu was filtered by
    final p = st.place;
    if (p != null) {
      switch (p.kind) {
        case 'pin':
          _pin = (p.lat!, p.lng!);
          _placeBy = 'map';
          // start the address from the pin's district and street; the customer adds the villa or flat
          if (_address.text.trim().isEmpty && p.label != null) _address.text = p.label!;
        case 'area':
          _area = p.areaId;
          _placeBy = 'area';
        default:
          _fulfillment = 'pickup';
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = AppScope.of(context);
    final l = s.lang;
    _branch ??= s.branches.any((b) => b.id == s.branch) ? s.branch : (s.branches.isNotEmpty ? s.branches.first.id : null);
    // the owner's rule: banquets, cooking service or many lamb/fish meals are paid by card only
    final c = s.config;
    final meals = s.cart.where((x) => c.onlineCounted.contains(x.item.categoryId)).fold<int>(0, (n, x) => n + x.qty);
    final onlineOnly = c.onlineOnly && (s.cart.any((x) => c.onlineAlways.contains(x.item.categoryId)) || meals > c.onlineMaxMeals);
    final payments = onlineOnly ? c.payments.where((m) => m == 'card').toList() : c.payments;
    if (_payment == null || !payments.contains(_payment)) _payment = payments.isNotEmpty ? payments.first : null;
    // dishes in the cart that the chosen branch does not make
    final missing = s.cart.where((c) => !c.item.availableAt(_branch)).map((c) => c.item.name.of(l)).toSet().toList();
    final blocked = !s.config.takingOrders || missing.isNotEmpty || _payment == null;
    String? req(String? v) => (v == null || v.trim().isEmpty) ? tr('required', l) : null;
    // the branch stopped delivering meals: pickup only (banquets and the cooking service still deliver)
    final noDelivery = s.cartHasMeal && !(s.branches.where((b) => b.id == _branch).firstOrNull?.mealDelivery ?? true);
    if (noDelivery) _fulfillment = 'pickup';
    final del = _delivery(s);
    final delSub = del.free
        ? tr('free_delivery', l)
        : del.base > 0
            ? '${tr('delivery_fee', l)}: ${money(del.base)} ${tr('aed', l)}'
            : tr('free_delivery', l);

    return Scaffold(
      appBar: AppBar(title: Text(tr('checkout', l))),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(16), children: [
          if (!s.config.takingOrders)
            Container(
              margin: const EdgeInsets.only(bottom: 14),
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(color: const Color(0xFFFBE3E0), borderRadius: BorderRadius.circular(14)),
              child: Text(tr('paused', l), style: const TextStyle(color: Brand.red, fontWeight: FontWeight.w700)),
            ),
          _Card(title: tr('branch', l), children: [
            for (final b in s.branches)
              _Choice(
                selected: _branch == b.id,
                title: b.name.of(l),
                subtitle: b.address.of(l),
                onTap: () {
                  setState(() => _branch = b.id);
                  s.setBranch(b.id);
                },
              ),
            if (missing.isNotEmpty)
              Text('${missing.join('، ')}: ${tr('not_here', l)}', style: const TextStyle(color: Brand.red, fontWeight: FontWeight.w700)),
          ]),
          _Card(title: tr('fulfillment', l), children: [
            Row(children: [
              Expanded(child: _Choice(selected: _fulfillment == 'delivery', enabled: !noDelivery, title: tr('deliver', l), subtitle: delSub,
                  onTap: () { if (!noDelivery) setState(() => _fulfillment = 'delivery'); })),
              const SizedBox(width: 10),
              Expanded(child: _Choice(selected: _fulfillment == 'pickup', title: tr('pickup', l), subtitle: '', onTap: () => setState(() => _fulfillment = 'pickup'))),
            ]),
            if (noDelivery)
              Padding(padding: const EdgeInsets.only(top: 4), child: Text(tr('delivery_off_note', l), style: const TextStyle(color: Brand.red, fontWeight: FontWeight.w700))),
            if (_fulfillment == 'delivery' && del.left > 0 && del.base > 0)
              Container(
                margin: const EdgeInsets.only(top: 8),
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                decoration: BoxDecoration(color: const Color(0xFFFFF3D9), borderRadius: BorderRadius.circular(12)),
                child: Row(children: [
                  const Icon(Icons.local_shipping_outlined, color: Brand.gold2, size: 20),
                  const SizedBox(width: 8),
                  Expanded(child: Text(tr('free_hint', l).replaceAll(':n', '${del.left}'), style: const TextStyle(color: Brand.brown, fontWeight: FontWeight.w700))),
                ]),
              ),
            const SizedBox(height: 6),
            if (!_editContact)
              _SavedRow(
                icon: Icons.person_rounded,
                title: _name.text.trim(),
                lines: [_phone.text.trim()],
                ltrLines: true,
                change: tr('change', l),
                onChange: () => setState(() => _editContact = true),
              )
            else ...[
              TextFormField(controller: _name, decoration: InputDecoration(labelText: tr('name', l)), validator: req, textInputAction: TextInputAction.next),
              const SizedBox(height: 12),
              TextFormField(
                controller: _phone,
                decoration: InputDecoration(labelText: tr('phone', l), hintText: '05X XXX XXXX'),
                keyboardType: TextInputType.phone,
                textDirection: TextDirection.ltr,
                validator: (v) => req(v) ?? (RegExp(r'^[0-9+\s-]{7,20}$').hasMatch(v!.trim()) ? null : tr('required', l)),
              ),
            ],
            if (_fulfillment == 'delivery') ...[
              const SizedBox(height: 12),
              if (!_editAddress && (!_usesArea(s) || _area != null || s.areas.isEmpty))
                _SavedRow(
                  icon: Icons.location_on_rounded,
                  title: tr('deliver_here', l),
                  lines: [
                    if (_usesArea(s) && _area != null)
                      [
                        s.areas.where((a) => a.id == _area).map((a) => a.name.of(l)).firstOrNull ?? '',
                        if (!del.free && del.fee > 0) '${tr('delivery_fee', l)}: ${money(del.fee)} ${tr('aed', l)}',
                      ].where((x) => x.isNotEmpty).join(' · '),
                    _address.text.trim(),
                  ],
                  change: tr('change', l),
                  onChange: () => setState(() => _editAddress = true),
                )
              else ...[
                _placeCard(s, l),
                const SizedBox(height: 10),
                TextFormField(controller: _address, decoration: InputDecoration(labelText: tr('address', l)), validator: req, maxLines: 2),
              ],
            ],
            const SizedBox(height: 12),
            TextFormField(controller: _notes, decoration: InputDecoration(labelText: tr('notes', l)), maxLines: 2),
          ]),
          _whenCard(s, l),
          _savingsCard(s, l),
          _Card(title: tr('payment', l), children: [
            if (onlineOnly)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Text(
                    payments.isEmpty ? tr('online_only_no_card', l) : tr('online_only', l).replaceAll(':n', '${c.onlineMaxMeals}'),
                    style: TextStyle(color: payments.isEmpty ? Brand.red : Brand.brown, height: 1.5)),
              ),
            for (final m in payments)
              _Choice(
                selected: _payment == m,
                title: tr(m == 'whatsapp' ? 'pay_wa' : 'pay_$m', l),
                subtitle: tr(m == 'whatsapp' ? 'pay_wa_sub' : 'pay_${m}_sub', l) +
                    (m == 'cash' && s.config.cashFee > 0 ? '\n${tr('cash_fee', l)}: + ${money(s.config.cashFee)} ${tr('aed', l)}' : ''),
                onTap: () => setState(() => _payment = m),
              ),
          ]),
          _summaryCard(s, l),
          if (_error != null) Padding(padding: const EdgeInsets.only(bottom: 10), child: Text(_error!, style: const TextStyle(color: Brand.red))),
        ]),
      ),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: FilledButton(
            style: _payment == 'whatsapp' ? FilledButton.styleFrom(backgroundColor: Brand.whatsapp) : null,
            onPressed: _busy || s.cart.isEmpty || blocked ? null : () => _submit(s),
            child: _busy
                ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                : Text('${tr(switch (_payment) { 'card' => 'submit_card', 'cash' => 'submit_cash', _ => 'submit_wa' }, l)} · ${money(_sums(s).total)} ${tr('aed', l)}'),
          ),
        ),
      ),
    );
  }

  /// Map pin or area list. Both pick the branch: an area belongs to its branch, a pin goes to
  /// the nearest branch.
  Widget _placeCard(AppState s, String l) {
    final areas = s.areas;
    if (_area != null && !areas.any((a) => a.id == _area)) _area = null;
    if (areas.isEmpty) _placeBy = 'map'; // server without area lists yet
    final branchOf = _usesArea(s) && _area != null
        ? areas.where((a) => a.id == _area).map((a) => a.branchId).firstOrNull
        : (_pin != null ? s.nearestBranch(_pin!) : null);
    final branchName = s.branches.where((b) => b.id == branchOf).map((b) => b.name.of(l)).firstOrNull;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Text(tr('where_deliver', l), style: const TextStyle(fontWeight: FontWeight.w800, color: Brand.brown)),
      const SizedBox(height: 8),
      if (areas.isNotEmpty)
        SegmentedButton<String>(
        segments: [
          ButtonSegment(value: 'map', icon: const Icon(Icons.map_outlined), label: Text(tr('by_map', l))),
          ButtonSegment(value: 'area', icon: const Icon(Icons.list_alt), label: Text(tr('by_area', l))),
        ],
        selected: {_placeBy},
        showSelectedIcon: false,
        onSelectionChanged: (v) => setState(() {
          _placeBy = v.first;
          _syncBranch(s);
        }),
      ),
      if (areas.isNotEmpty) const SizedBox(height: 10),
      if (_placeBy == 'map') _pinTile(s, l),
      if (_placeBy == 'map' && _feesVary(s)) const SizedBox(height: 10),
      if (_placeBy == 'area' || _feesVary(s))
        DropdownButtonFormField<int>(
          key: const Key('area'),
          initialValue: _area,
          isExpanded: true,
          decoration: InputDecoration(labelText: tr(_placeBy == 'map' ? 'area_for_fee' : 'area', l)),
          validator: (v) => v == null ? tr('area_or_map', l) : null,
          items: [
            for (final b in s.branches) ...[
              DropdownMenuItem<int>(enabled: false, value: -b.id, child: Text(b.name.of(l), style: const TextStyle(color: Brand.gold2, fontWeight: FontWeight.w800))),
              for (final a in b.areas) DropdownMenuItem<int>(value: a.id, child: Padding(
                  padding: const EdgeInsetsDirectional.only(start: 12),
                  child: Text(a.fee > 0 ? '${a.name.of(l)}  (+${money(a.fee)} ${tr('aed', l)})' : a.name.of(l)))),
            ],
          ],
          onChanged: (v) => setState(() {
            _area = v;
            _syncBranch(s);
          }),
        ),
      if (branchName != null)
        Padding(
          padding: const EdgeInsets.only(top: 6),
          child: Text(tr('served_by', l).replaceAll(':b', branchName), style: const TextStyle(color: Brand.gold2, fontWeight: FontWeight.w700)),
        ),
    ]);
  }

  /// Point the order at the branch that serves the chosen area or pin.
  void _syncBranch(AppState s) {
    if (_fulfillment != 'delivery') return;
    final id = _usesArea(s) && _area != null
        ? s.areas.where((a) => a.id == _area).map((a) => a.branchId).firstOrNull
        : (_pin != null ? s.nearestBranch(_pin!) : null);
    if (id != null && id != _branch) {
      _branch = id;
      s.setBranch(id);
    }
  }

  Widget _pinTile(AppState s, String l) => Material(
        color: _pin != null ? const Color(0xFFEFF7EC) : Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: _pin != null ? const Color(0xFF7FB36A) : Brand.line, width: 1.5)),
        child: ListTile(
          key: const Key('pin'),
          leading: Icon(_pin != null ? Icons.check_circle : Icons.map_outlined, color: _pin != null ? const Color(0xFF3E8A2E) : Brand.gold2),
          title: Text(tr(_pin != null ? 'location_set' : 'set_on_map', l), style: const TextStyle(fontWeight: FontWeight.w700)),
          trailing: Text(_pin != null ? tr('change', l) : '', style: const TextStyle(color: Brand.gold2, fontWeight: FontWeight.w700)),
          onTap: () async {
            final p = await LocationPicker.open(context, initial: _pin == null ? null : LatLng(_pin!.$1, _pin!.$2));
            if (p != null) {
              setState(() {
                _pin = (p.latitude, p.longitude);
                _syncBranch(s);
              });
            }
          },
        ),
      );

  static DateTime _abuDhabiNow() {
    final u = DateTime.now().toUtc().add(const Duration(hours: 4));
    return DateTime(u.year, u.month, u.day, u.hour, u.minute);
  }

  static int _mins(String hm) {
    final p = hm.split(':');
    return int.parse(p[0]) * 60 + int.parse(p[1]);
  }

  /// The choices: each day with its times. Ordinary meals: today only, at least [AppConfig.meal]
  /// minutes ahead. Banquets and the cooking service: [lead] hours ahead, on any of the next days.
  List<(DateTime, List<DateTime>)> _days(AppConfig c, int lead) {
    final now = _abuDhabiNow();
    final earliest = now.add(Duration(minutes: (lead > 0 ? lead * 60 : c.meal) - 5));
    final out = <(DateTime, List<DateTime>)>[];
    for (var i = 0; i <= (lead > 0 ? c.days : 0); i++) {
      final d = DateTime(now.year, now.month, now.day + i);
      final slots = <DateTime>[
        for (var m = _mins(c.open); m <= _mins(c.last); m += c.step)
          if (!d.add(Duration(minutes: m)).isBefore(earliest)) d.add(Duration(minutes: m)),
      ];
      if (slots.isNotEmpty) out.add((d, slots));
    }
    return out;
  }

  bool _openNow(AppConfig c) {
    final n = _abuDhabiNow();
    final m = n.hour * 60 + n.minute;
    return m >= _mins(c.open) && m <= _mins(c.last);
  }

  String _fmt(DateTime t) {
    String two(int v) => v.toString().padLeft(2, '0');
    return '${t.year}-${two(t.month)}-${two(t.day)}T${two(t.hour)}:${two(t.minute)}';
  }

  String _time(DateTime t) => MaterialLocalizations.of(context).formatTimeOfDay(TimeOfDay.fromDateTime(t));

  Widget _whenCard(AppState s, String l) {
    final c = s.config;
    final lead = s.leadHours;
    final days = _days(c, lead);
    final noAsap = lead > 0 || !_openNow(c);
    final later = _later || noAsap;
    var dayIdx = 0;
    if (_at != null) {
      final i = days.indexWhere((d) => d.$2.contains(_at));
      if (i >= 0) {
        dayIdx = i;
      } else {
        _at = null;
      }
    }
    if (later && _at == null && days.isNotEmpty) _at = days.first.$2.first;
    const week = {'ar': ['الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد'], 'en': ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']};
    final now = _abuDhabiNow();
    String dayName(DateTime d) {
      final diff = DateTime(d.year, d.month, d.day).difference(DateTime(now.year, now.month, now.day)).inDays;
      if (diff == 0) return tr('today', l);
      if (diff == 1) return tr('tomorrow', l);
      return '${week[l]![d.weekday - 1]} ${d.day}/${d.month}';
    }

    final noteText = days.isEmpty ? tr('closed_today', l) : (lead > 0 ? tr('lead_note', l).replaceAll(':h', '$lead') : null);
    return _Card(title: tr('when', l), children: [
      _Choice(selected: !later, enabled: !noAsap, title: tr('asap', l), subtitle: tr('asap_sub', l), onTap: () => setState(() => _later = false)),
      _Choice(selected: later, title: tr('later', l), subtitle: tr('pick_time', l), onTap: () => setState(() => _later = true)),
      Text(tr('hours_note', l).replaceAll(':o', _time(DateTime(2000, 1, 1, _mins(c.open) ~/ 60, _mins(c.open) % 60))).replaceAll(':l', _time(DateTime(2000, 1, 1, _mins(c.last) ~/ 60, _mins(c.last) % 60))),
          style: const TextStyle(color: Brand.muted, fontSize: 13)),
      const SizedBox(height: 8),
      if (noteText != null)
        Container(
          margin: const EdgeInsets.only(bottom: 8),
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(color: const Color(0xFFFFF3DC), borderRadius: BorderRadius.circular(12), border: Border.all(color: Brand.gold)),
          child: Text(noteText, style: const TextStyle(fontWeight: FontWeight.w700, color: Brand.brown)),
        ),
      if (later && days.isNotEmpty)
        Row(children: [
          if (lead > 0) ...[
            Expanded(
              child: DropdownButtonFormField<int>(
                initialValue: dayIdx,
                isExpanded: true,
                decoration: InputDecoration(labelText: tr('day', l)),
                items: [for (var i = 0; i < days.length; i++) DropdownMenuItem(value: i, child: Text(dayName(days[i].$1)))],
                onChanged: (i) => setState(() => _at = days[i!].$2.first),
              ),
            ),
            const SizedBox(width: 10),
          ],
          Expanded(
            child: DropdownButtonFormField<DateTime>(
              key: ValueKey(dayIdx),
              initialValue: _at,
              isExpanded: true,
              decoration: InputDecoration(labelText: tr('time', l)),
              items: [for (final t in days[dayIdx].$2) DropdownMenuItem(value: t, child: Text(_time(t)))],
              onChanged: (t) => setState(() => _at = t),
            ),
          ),
        ]),
    ]);
  }

  Future<void> _submit(AppState s) async {
    if (!_form.currentState!.validate() || _branch == null) return;
    if (_fulfillment == 'delivery' && _placeBy == 'map' && _pin == null) {
      return setState(() => _error = tr('area_or_map', s.lang));
    }
    final later = _later || s.leadHours > 0 || !_openNow(s.config);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final order = await s.api.placeOrder(
        s.orderBody(
          branchId: _branch!,
          name: _name.text.trim(),
          phone: _phone.text.trim(),
          fulfillment: _fulfillment,
          address: _address.text.trim(),
          notes: _notes.text.trim(),
          payment: _payment!,
          scheduledAt: later && _at != null ? _fmt(_at!) : null,
          location: _placeBy == 'map' ? _pin : null,
          areaId: _usesArea(s) ? _area : null,
          usePoints: _sums(s).points,
        ),
        s.lang,
      );
      await s.rememberOrder(order.code);
      if (s.signedIn) s.refreshMe(); // the server saved the name, address and pin
      s.clearCart();
      // WhatsApp opens the chat with the order typed out; card opens Stripe's secure payment page;
      // a cash order is already with the restaurant.
      if (order.redirect case final url?) await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
      if (!mounted) return;
      Navigator.of(context).pushReplacement(MaterialPageRoute(builder: (_) => OrderScreen(code: order.code)));
    } catch (e) {
      setState(() => _error = '$e');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }
}

/// Saved details as a tidy card: an icon, a bold title, a few lines, and a "Change" button.
class _SavedRow extends StatelessWidget {
  final IconData icon;
  final String title;
  final List<String> lines;
  final bool ltrLines;
  final String change;
  final VoidCallback onChange;
  const _SavedRow({required this.icon, required this.title, required this.lines, required this.change, required this.onChange, this.ltrLines = false});

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(14), border: Border.all(color: Brand.line)),
        child: Row(children: [
          Container(
            width: 44,
            height: 44,
            decoration: const BoxDecoration(color: Color(0xFFF6EBD6), shape: BoxShape.circle),
            child: Icon(icon, color: Brand.brown),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
              for (final x in lines)
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Text(x, textDirection: ltrLines ? TextDirection.ltr : null, style: const TextStyle(color: Brand.muted, height: 1.4)),
                ),
            ]),
          ),
          OutlinedButton(
            onPressed: onChange,
            style: OutlinedButton.styleFrom(foregroundColor: Brand.red, side: const BorderSide(color: Brand.red), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10))),
            child: Text(change),
          ),
        ]),
      );
}

class _Card extends StatelessWidget {
  final String title;
  final List<Widget> children;
  const _Card({required this.title, required this.children});

  @override
  Widget build(BuildContext context) => Container(
        margin: const EdgeInsets.only(bottom: 14),
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(color: Brand.card, borderRadius: BorderRadius.circular(18), border: Border.all(color: Brand.line)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Text(title, style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: 10),
          ...children,
        ]),
      );
}

class _Choice extends StatelessWidget {
  final bool selected;
  final bool enabled;
  final String title;
  final String subtitle;
  final VoidCallback onTap;
  const _Choice({required this.selected, required this.title, required this.subtitle, required this.onTap, this.enabled = true});

  @override
  Widget build(BuildContext context) => Opacity(
        opacity: enabled ? 1 : .5,
        child: Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Material(
            color: selected ? const Color(0xFFFFF8EA) : Colors.white,
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: selected ? Brand.brown : Brand.line, width: 1.5)),
            child: InkWell(
              borderRadius: BorderRadius.circular(14),
              onTap: enabled ? onTap : null,
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Row(children: [
                  Icon(selected ? Icons.radio_button_checked : Icons.radio_button_off, color: Brand.brown, size: 20),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
                      if (subtitle.isNotEmpty) Text(subtitle, style: const TextStyle(color: Brand.muted, fontSize: 12)),
                    ]),
                  ),
                ]),
              ),
            ),
          ),
        ),
      );
}
