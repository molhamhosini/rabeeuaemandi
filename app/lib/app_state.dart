import 'dart:convert';

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:geocoding/geocoding.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'models.dart';

class CartLine {
  final MenuItem item;
  final ItemOption? option;
  final List<Addon> addons;
  /// The customer's note for this dish ("less salt"); lines with different notes stay apart.
  final String note;
  int qty;
  CartLine(this.item, this.option, this.qty, [this.addons = const [], this.note = '']);

  double get unitPrice => (option?.price ?? item.price ?? 0) + addons.fold(0.0, (a, x) => a + x.price);
  double get total => unitPrice * qty;
  String get key => lineKey(item, option, addons, note);

  /// "Mandi, Number of plates: 3, Extra chutney ×2"
  String addonsLabel(String lang) {
    final parts = <String>[];
    for (final g in item.addonGroups) {
      for (final a in g.addons) {
        final n = addons.where((x) => x.id == a.id).length;
        if (n == 0) continue;
        parts.add(g.isCounter && g.addons.length == 1 ? '${g.name.of(lang)}: $n' : '${a.name.of(lang)}${n > 1 ? ' ×$n' : ''}');
      }
    }
    return parts.join(lang == 'en' ? ', ' : '، ');
  }

  static String lineKey(MenuItem item, ItemOption? option, List<Addon> addons, [String note = '']) =>
      '${item.id}:${option?.id ?? ''}:${(addons.map((a) => a.id).toList()..sort()).join(',')}:$note';
}

/// Holds language, menu data and the cart. Widgets rebuild via ListenableBuilder.
class AppState extends ChangeNotifier {
  final Api api;
  AppState(this.api);

  String lang = 'ar';
  bool loading = true;
  String? error;
  AppConfig config = AppConfig(false, '');
  List<Category> categories = [];
  List<Branch> branches = [];
  final List<CartLine> cart = [];
  final List<String> myOrders = [];
  /// The signed-in customer, or null for a guest. The token is kept in the phone's storage.
  Customer? customer;
  bool get signedIn => customer != null;
  /// Where the customer wants their food: picked on the location screen after the splash.
  /// It decides the branch, so the menu only shows that branch's dishes.
  DeliveryPlace? place;

  /// The branch the customer picked; dishes another branch does not make are hidden.
  int? branch;

  /// The dishes of a section that the picked branch makes.
  List<MenuItem> itemsOf(Category c) => c.items.where((i) => i.availableAt(branch)).toList();

  Future<void> setBranch(int? id) async {
    branch = id;
    final p = await SharedPreferences.getInstance();
    id == null ? await p.remove('branch') : await p.setInt('branch', id);
    notifyListeners();
  }

  /// Save where to deliver (or pickup branch) and switch the menu to the branch that serves it.
  Future<void> setPlace(DeliveryPlace p) async {
    place = p;
    final id = switch (p.kind) {
      'area' => areas.where((a) => a.id == p.areaId).map((a) => a.branchId).firstOrNull,
      'pin' => nearestBranch((p.lat!, p.lng!)),
      _ => p.branchId,
    };
    (await SharedPreferences.getInstance()).setString('place', jsonEncode(p.toJson()));
    await setBranch(id ?? branch);
    if (p.kind == 'pin' && p.label == null) _nameThePin(p);
  }

  /// Look up the district and street of a map pin, so the top bar shows the customer's address.
  Future<void> _nameThePin(DeliveryPlace p) async {
    if (kIsWeb) return;
    try {
      final marks = await Geocoding(locale: Locale(lang)).placemarkFromCoordinates(p.lat!, p.lng!);
      if (marks.isEmpty) return;
      final m = marks.first;
      // a plus code ("8GQ4+X2") is no help to the customer
      bool useful(String? t) => t != null && t.trim().isNotEmpty && !t.contains('+');
      final parts = <String>[];
      for (final t in [m.subLocality, m.thoroughfare ?? m.street, if (m.subLocality == null || m.subLocality!.isEmpty) m.locality]) {
        if (useful(t) && !parts.contains(t!.trim())) parts.add(t.trim());
      }
      if (parts.isEmpty || place != p) return;
      place = DeliveryPlace.pin(p.lat!, p.lng!, parts.join(lang == 'ar' ? '، ' : ', '));
      (await SharedPreferences.getInstance()).setString('place', jsonEncode(place!.toJson()));
      notifyListeners();
    } catch (_) {
      // no map service on this phone: the bar falls back to the saved address
    }
  }

  /// "Al Khalidiyah · Al Danah Branch" for the bar on top of the home and menu pages.
  String placeLabel(String l) {
    final p = place;
    final b = branches.where((x) => x.id == branch).map((x) => x.name.of(l)).firstOrNull ?? '';
    if (p == null) return b;
    final where = switch (p.kind) {
      'area' => areas.where((a) => a.id == p.areaId).map((a) => a.name.of(l)).firstOrNull ?? '',
      'pin' => p.label ??
          ((customer?.address ?? '').trim().isNotEmpty ? customer!.address!.trim() : (l == 'ar' ? 'موقعي على الخريطة' : 'My map location')),
      _ => l == 'ar' ? 'استلام من الفرع' : 'Pickup',
    };
    return b.isEmpty ? where : '$where · $b';
  }

  List<Area> get areas => branches.expand((b) => b.areas).toList();
  /// Some delivery costs money (then the app stops promising free delivery everywhere).
  bool get anyDeliveryFee => branches.any((b) => b.deliveryFee > 0 || b.areas.any((a) => a.fee > 0));

  /// The branch closest to a map pin (straight-line distance), or null when branches have no location.
  int? nearestBranch((double, double) p) {
    int? best;
    var bestD = double.infinity;
    for (final b in branches) {
      final loc = b.location;
      if (loc == null) continue;
      final dLat = loc.$1 - p.$1, dLng = (loc.$2 - p.$2) * 0.91; // cos(24°) for longitude
      final d = dLat * dLat + dLng * dLng;
      if (d < bestD) {
        bestD = d;
        best = b.id;
      }
    }
    return best;
  }

  /// Drinks, salads, sweets and rice the dish page suggests adding: no choices needed, served at this branch.
  List<MenuItem> suggestionsFor(MenuItem item) {
    const order = ['drinks', 'salads', 'sweets', 'rice'];
    final cats = categories.where((c) => order.contains(c.slug)).toList()..sort((a, b) => order.indexOf(a.slug) - order.indexOf(b.slug));
    if (cats.any((c) => c.id == item.categoryId)) return const [];
    return [for (final c in cats) ...c.items.where((i) => !i.hasChoices && i.price != null && i.availableAt(branch))];
  }

  /// How many of a dish (any choices) are in the cart.
  int inCart(MenuItem item) => cart.where((l) => l.item.id == item.id).fold(0, (t, l) => t + l.qty);

  /// The cart holds a meal (anything but a banquet or the cooking service), which a branch can stop delivering.
  bool get cartHasMeal {
    final big = categories.where((c) => c.slug == 'banquets' || c.slug == 'cooking-service').map((c) => c.id).toSet();
    return cart.any((x) => !big.contains(x.item.categoryId));
  }

  List<MenuItem> get featured => categories.expand((c) => c.items).where((i) => i.featured && i.availableAt(branch)).toList();
  int get count => cart.fold(0, (a, l) => a + l.qty);
  double get subtotal => cart.fold(0.0, (a, l) => a + l.total);

  Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    lang = prefs.getString('lang') ?? 'ar';
    branch = prefs.getInt('branch');
    final savedPlace = prefs.getString('place');
    if (savedPlace != null) {
      try {
        place = DeliveryPlace.fromJson(jsonDecode(savedPlace));
        // a pin saved before addresses were looked up gets its name now
        if (place!.kind == 'pin' && place!.label == null) _nameThePin(place!);
      } catch (_) {}
    }
    myOrders.addAll(prefs.getStringList('orders') ?? []);
    promoSeen = prefs.getInt('promo_seen') ?? 0;
    api.token = prefs.getString('token');
    final saved = prefs.getString('customer');
    if (api.token != null && saved != null) customer = Customer.fromJson(jsonDecode(saved));
    await load();
    if (api.token != null) refreshMe();
  }

  /// The last announcement the customer has seen (its id), and whether it popped up since the app opened.
  int promoSeen = 0;
  bool promoShown = false;
  bool get promoUnread => config.promo != null && config.promo!.id != promoSeen;

  Future<void> markPromoSeen() async {
    final p = config.promo;
    if (p == null) return;
    promoSeen = p.id;
    (await SharedPreferences.getInstance()).setInt('promo_seen', p.id);
    notifyListeners();
  }

  Future<void> load() async {
    loading = true;
    error = null;
    notifyListeners();
    try {
      final r = await Future.wait([api.config(lang), api.menu(lang), api.branches(lang)]);
      config = r[0] as AppConfig;
      categories = r[1] as List<Category>;
      branches = r[2] as List<Branch>;
    } catch (e) {
      error = '$e';
    }
    loading = false;
    notifyListeners();
  }

  /// Signed in after the code was right: keep the token so the customer stays signed in.
  Future<void> signedInAs(String token, Customer c) async {
    api.token = token;
    final p = await SharedPreferences.getInstance();
    await p.setString('token', token);
    await _setCustomer(c);
    if (branch == null && c.branchId != null) await setBranch(c.branchId);
  }

  Future<void> _setCustomer(Customer c) async {
    customer = c;
    (await SharedPreferences.getInstance()).setString('customer', jsonEncode(c.toJson()));
    notifyListeners();
  }

  /// Fetch the latest name/address; a refused token means the sign-in ended.
  Future<void> refreshMe() async {
    try {
      await _setCustomer(await api.me(lang));
    } on UnauthorizedException {
      await _forget();
    } catch (_) {
      // offline: keep the saved copy
    }
  }

  Future<void> updateProfile({String? name, String? address}) async {
    await _setCustomer(await api.updateMe({'name': ?name, 'address': ?address}, lang));
  }

  Future<void> signOut() async {
    try {
      await api.logout(lang);
    } catch (_) {}
    await _forget();
  }

  Future<void> deleteAccount() async {
    await api.deleteAccount(lang);
    await _forget();
  }

  Future<void> _forget() async {
    api.token = null;
    customer = null;
    final p = await SharedPreferences.getInstance();
    await p.remove('token');
    await p.remove('customer');
    notifyListeners();
  }

  Future<void> toggleLang() async {
    lang = lang == 'ar' ? 'en' : 'ar';
    (await SharedPreferences.getInstance()).setString('lang', lang);
    notifyListeners();
  }

  void add(MenuItem item, [ItemOption? option, List<Addon> addons = const [], int qty = 1, String note = '']) {
    final key = CartLine.lineKey(item, option, addons, note);
    final ex = cart.where((l) => l.key == key);
    if (ex.isNotEmpty) {
      ex.first.qty += qty;
    } else {
      cart.add(CartLine(item, option, qty, addons, note));
    }
    notifyListeners();
  }

  /// The most notice any dish in the cart needs, in hours.
  int get leadHours => cart.fold(0, (m, l) => l.item.leadHours > m ? l.item.leadHours : m);

  void changeQty(CartLine line, int delta) {
    line.qty += delta;
    if (line.qty <= 0) cart.remove(line);
    notifyListeners();
  }

  void clearCart() {
    cart.clear();
    notifyListeners();
  }

  Future<void> rememberOrder(String code) async {
    myOrders.insert(0, code);
    (await SharedPreferences.getInstance()).setStringList('orders', myOrders.take(20).toList());
  }

  Map<String, dynamic> orderBody({
    required int branchId,
    required String name,
    required String phone,
    required String fulfillment,
    required String address,
    required String notes,
    required String payment,
    String? scheduledAt,
    (double, double)? location,
    int? areaId,
    int usePoints = 0,
  }) =>
      {
        if (usePoints > 0) 'use_points': usePoints,
        'branch_id': branchId,
        'customer_name': name,
        'customer_phone': phone,
        'fulfillment': fulfillment,
        'address': address,
        'notes': notes,
        'payment_method': payment,
        if (scheduledAt != null) 'scheduled_at': scheduledAt,
        if (location != null && fulfillment == 'delivery') ...{'lat': location.$1, 'lng': location.$2},
        if (areaId != null && fulfillment == 'delivery') 'area_id': areaId,
        'items': cart.map((l) => {'item_id': l.item.id, 'option_id': l.option?.id, 'addon_ids': l.addons.map((a) => a.id).toList(), 'quantity': l.qty, if (l.note.isNotEmpty) 'note': l.note}).toList(),
      };

  String encodeCart() => jsonEncode(cart.map((l) => l.key).toList());
}

/// The app's state comes from `provider`: `AppScope.of(context)` rebuilds the widget when the
/// state changes (context.watch), `AppScope.read(context)` reads it once (context.read).
abstract final class AppScope {
  static AppState of(BuildContext context) => context.watch<AppState>();
  static AppState read(BuildContext context) => context.read<AppState>();
}
