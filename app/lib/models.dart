/// Bilingual text as returned by the API: {"ar": "...", "en": "..."}.
class L10nText {
  final String ar;
  final String en;
  const L10nText(this.ar, this.en);

  factory L10nText.fromJson(dynamic j) {
    if (j is Map) return L10nText('${j['ar'] ?? ''}', '${j['en'] ?? j['ar'] ?? ''}');
    return const L10nText('', '');
  }

  String of(String lang) => lang == 'en' ? (en.isNotEmpty ? en : ar) : (ar.isNotEmpty ? ar : en);
  bool get isEmpty => ar.isEmpty && en.isEmpty;
}

class ItemOption {
  final int id;
  final L10nText name;
  final double price;
  /// A picture for the choice; null shows no picture.
  final String? image;
  ItemOption(this.id, this.name, this.price, [this.image]);

  factory ItemOption.fromJson(Map<String, dynamic> j) =>
      ItemOption(j['id'] as int, L10nText.fromJson(j['name']), (j['price'] as num).toDouble(), j['image'] as String?);
}

/// One extra choice on a dish (a rice type, a serving style, an extra like chutney).
class Addon {
  final int id;
  final L10nText name;
  final double price; // added to the dish price
  final String? image;
  /// Picking this choice caps the plate counter (a lamb cut "مفاصل" goes on up to 5 plates, "مفطح" on 1).
  final int? maxPlates;
  Addon(this.id, this.name, this.price, [this.image, this.maxPlates]);

  factory Addon.fromJson(Map<String, dynamic> j) => Addon(j['id'] as int, L10nText.fromJson(j['name']),
      (j['price'] as num).toDouble(), j['image'] as String?, (j['max_plates'] as num?)?.toInt());
}

class AddonGroup {
  final int id;
  final L10nText name;
  final bool multiple;
  final bool required;
  final List<Addon> addons;
  /// Above 0: a counter with this many at most (number of plates, 1 to 8 per lamb).
  final int maxQty;
  /// Pictures of 1, 2, 3... plates: the counter is shown as picture choices.
  final List<String> countImages;
  AddonGroup(this.id, this.name, this.multiple, this.required, this.addons, [this.maxQty = 0, this.countImages = const []]);

  bool get isCounter => maxQty > 0;

  /// A plates counter with a picture for each count (a whole lamb on 1 to 5 plates).
  bool get pictured => isCounter && addons.length == 1 && countImages.length == maxQty;

  /// Paid extras in a multi-choice group are counted too (2 chutney); free choices are ticked.
  bool counted(Addon a) => isCounter || (multiple && a.price > 0);

  factory AddonGroup.fromJson(Map<String, dynamic> j) => AddonGroup(
        j['id'] as int,
        L10nText.fromJson(j['name']),
        j['multiple'] == true,
        j['required'] == true,
        ((j['addons'] as List?) ?? []).map((a) => Addon.fromJson(a)).toList(),
        (j['max_qty'] as num?)?.toInt() ?? 0,
        ((j['count_images'] as List?) ?? []).map((u) => u as String).toList(),
      );
}

class MenuItem {
  final int id;
  final int categoryId;
  final L10nText name;
  final L10nText description;
  final double? price;
  final String? image;
  final bool featured;
  final List<ItemOption> options;
  final List<AddonGroup> addonGroups;
  /// Hours of notice the dish needs (whole lambs: 3); 0 = can be made right away.
  final int leadHours;
  /// Branches that make this dish; empty = every branch.
  final List<int> branchIds;
  /// The owner marked this dish "free delivery": an order with it delivers free.
  final bool freeDelivery;

  MenuItem({
    required this.id,
    required this.categoryId,
    required this.name,
    required this.description,
    required this.price,
    required this.image,
    required this.featured,
    required this.options,
    this.addonGroups = const [],
    this.leadHours = 0,
    this.branchIds = const [],
    this.freeDelivery = false,
  });

  bool availableAt(int? branch) => branch == null || branchIds.isEmpty || branchIds.contains(branch);

  bool get hasOptions => options.isNotEmpty;
  bool get hasChoices => options.isNotEmpty || addonGroups.isNotEmpty;
  bool get isPhoto => (image?.contains('/photos/') ?? false) || (image?.contains('/menu/') ?? false);

  double get displayPrice {
    if (price != null) return price!;
    if (options.isEmpty) return 0;
    return options.map((o) => o.price).reduce((a, b) => a < b ? a : b);
  }

  factory MenuItem.fromJson(Map<String, dynamic> j) => MenuItem(
        id: j['id'] as int,
        categoryId: j['category_id'] as int,
        name: L10nText.fromJson(j['name']),
        description: L10nText.fromJson(j['description']),
        price: (j['price'] as num?)?.toDouble(),
        image: j['image'] as String?,
        featured: j['featured'] == true,
        options: ((j['options'] as List?) ?? []).map((o) => ItemOption.fromJson(o)).toList(),
        addonGroups: ((j['addon_groups'] as List?) ?? []).map((g) => AddonGroup.fromJson(g)).toList(),
        leadHours: (j['lead_hours'] as num?)?.toInt() ?? 0,
        branchIds: ((j['branch_ids'] as List?) ?? []).map((v) => (v as num).toInt()).toList(),
        freeDelivery: j['free_delivery'] == true,
      );
}

class Category {
  final int id;
  final String slug;
  final L10nText name;
  final L10nText note;
  final List<MenuItem> items;
  Category(this.id, this.slug, this.name, this.note, this.items);

  factory Category.fromJson(Map<String, dynamic> j) => Category(
        j['id'] as int,
        j['slug'] as String,
        L10nText.fromJson(j['name']),
        L10nText.fromJson(j['note']),
        ((j['items'] as List?) ?? []).map((i) => MenuItem.fromJson(i)).toList(),
      );
}

class Branch {
  final int id;
  final L10nText name;
  final L10nText address;
  final List<String> phones;
  final String whatsapp;
  final String? mapUrl;
  final double deliveryFee;
  /// Where the branch is (lat, lng), to send a map pin to the nearest branch.
  final (double, double)? location;
  /// The areas this branch delivers to.
  final List<Area> areas;
  /// False while the branch has stopped delivering meals (pickup still works; banquets still deliver).
  final bool mealDelivery;
  Branch(this.id, this.name, this.address, this.phones, this.whatsapp, this.mapUrl, this.deliveryFee, [this.location, this.areas = const [], this.mealDelivery = true]);

  factory Branch.fromJson(Map<String, dynamic> j) => Branch(
        j['id'] as int,
        L10nText.fromJson(j['name']),
        L10nText.fromJson(j['address']),
        ((j['phones'] as List?) ?? []).map((e) => '$e').toList(),
        '${j['whatsapp'] ?? ''}',
        j['map_url'] as String?,
        (j['delivery_fee'] as num?)?.toDouble() ?? 0,
        j['location'] is Map ? ((j['location']['lat'] as num).toDouble(), (j['location']['lng'] as num).toDouble()) : null,
        ((j['areas'] as List?) ?? []).map((a) => Area((a['id'] as num).toInt(), L10nText.fromJson(a['name']), (j['id'] as num).toInt(),
            (a['delivery_fee'] as num?)?.toDouble() ?? (j['delivery_fee'] as num?)?.toDouble() ?? 0)).toList(),
        j['meal_delivery'] != false,
      );
}

/// A delivery area such as Al Khalidiyah, served by one branch.
class Area {
  final int id;
  final L10nText name;
  final int branchId;
  /// Delivery fee to this area (far areas cost more; otherwise the branch fee).
  final double fee;
  const Area(this.id, this.name, this.branchId, [this.fee = 0]);
}

class AppConfig {
  final bool cardPayment;
  final String instagram;
  /// Ordering hours in Abu Dhabi time: first and last choice ("12:00", "23:30"), step in minutes,
  /// days banquets can be booked ahead, and minimum minutes for an ordinary meal.
  final String open, last;
  final int step, days, meal;
  /// Payment methods the owner has switched on, in order: card, cash, whatsapp.
  final List<String> payments;
  /// False while the owner has paused new orders from the admin.
  final bool takingOrders;
  /// The server has customer accounts (sign in with a code). Until it is updated, the app
  /// lets people order as guests.
  final bool accounts;
  /// Points and first-order discount, as the owner set them in Admin > Settings.
  final Loyalty loyalty;
  /// Extra AED added when the customer pays cash (0 = none).
  final double cashFee;
  /// The owner's rule: banquets and cooking service, or more than [onlineMaxMeals] lamb and fish meals,
  /// are paid by card only.
  final bool onlineOnly;
  final List<int> onlineAlways, onlineCounted;
  final int onlineMaxMeals;
  /// Free delivery from this many meals (0 = off); side dishes (these categories) don't count.
  final int freeMeals;
  final List<int> sideCategories;
  /// The owner's own home video (streamed), or null for the one built into the app.
  final String? heroVideo;
  /// The announcement picture the app shows when it opens, or null.
  final Promo? promo;
  AppConfig(this.cardPayment, this.instagram,
      {this.heroVideo, this.promo, this.freeMeals = 0, this.sideCategories = const [], this.cashFee = 0, this.onlineOnly = false, this.onlineAlways = const [], this.onlineCounted = const [], this.onlineMaxMeals = 5, this.open = '12:00', this.last = '23:30', this.step = 30, this.days = 30, this.meal = 30, this.payments = const ['whatsapp'], this.takingOrders = true, this.accounts = false, this.loyalty = const Loyalty()});

  factory AppConfig.fromJson(Map<String, dynamic> j) {
    final h = (j['hours'] as Map?) ?? {};
    return AppConfig(j['card_payment'] == true, '${j['instagram'] ?? ''}',
        open: '${h['open'] ?? '12:00'}', last: '${h['last'] ?? '23:30'}',
        step: (h['step'] as num?)?.toInt() ?? 30, days: (h['days'] as num?)?.toInt() ?? 30, meal: (h['meal'] as num?)?.toInt() ?? 30,
        payments: j['payment_methods'] is List
            ? (j['payment_methods'] as List).map((e) => '$e').toList()
            : [if (j['card_payment'] == true) 'card', 'whatsapp'],
        takingOrders: j['taking_orders'] != false,
        accounts: j['accounts'] == true,
        cashFee: (j['cash_fee'] as num?)?.toDouble() ?? 0,
        freeMeals: (((j['delivery'] as Map?)?['free_meals']) as num?)?.toInt() ?? 0,
        sideCategories: [for (final v in ((j['delivery'] as Map?)?['side_categories'] as List?) ?? const []) (v as num).toInt()],
        onlineOnly: (j['online_only'] as Map?)?['on'] == true,
        onlineAlways: [for (final v in ((j['online_only'] as Map?)?['always'] as List?) ?? const []) (v as num).toInt()],
        onlineCounted: [for (final v in ((j['online_only'] as Map?)?['counted'] as List?) ?? const []) (v as num).toInt()],
        onlineMaxMeals: (((j['online_only'] as Map?)?['max_meals']) as num?)?.toInt() ?? 5,
        heroVideo: j['hero_custom'] == true && j['hero_video'] is String ? j['hero_video'] as String : null,
        promo: j['promo'] is Map ? Promo.fromJson(j['promo']) : null,
        loyalty: j['loyalty'] is Map ? Loyalty.fromJson(j['loyalty']) : const Loyalty());
  }
}

/// An announcement from the owner (a new offer, news): a picture with an optional title and text.
class Promo {
  final int id;
  final String image;
  final L10nText title, text;
  const Promo(this.id, this.image, this.title, this.text);

  factory Promo.fromJson(Map j) =>
      Promo((j['id'] as num?)?.toInt() ?? 0, '${j['image']}', L10nText.fromJson(j['title']), L10nText.fromJson(j['text']));
}

/// Mirrors the server's LoyaltyService so the checkout can show the discount before ordering.
/// The server still works out the real amounts.
class Loyalty {
  final bool pointsOn;
  final double earnPerAed, pointValue;
  final int minRedeem, maxPercent;
  final bool firstOn;
  final String firstType; // percent | fixed
  final double firstValue, firstMax, firstMin;
  const Loyalty({
    this.pointsOn = false,
    this.earnPerAed = 1,
    this.pointValue = .05,
    this.minRedeem = 100,
    this.maxPercent = 50,
    this.firstOn = false,
    this.firstType = 'percent',
    this.firstValue = 0,
    this.firstMax = 0,
    this.firstMin = 0,
  });

  factory Loyalty.fromJson(Map j) {
    final p = (j['points'] as Map?) ?? {};
    final f = (j['first_order'] as Map?) ?? {};
    double d(Object? v, double or) => (v as num?)?.toDouble() ?? or;
    return Loyalty(
      pointsOn: p['enabled'] == true,
      earnPerAed: d(p['earn_per_aed'], 1),
      pointValue: d(p['point_value'], .05),
      minRedeem: (p['min_redeem'] as num?)?.toInt() ?? 100,
      maxPercent: (p['max_percent'] as num?)?.toInt() ?? 50,
      firstOn: f['enabled'] == true,
      firstType: '${f['type'] ?? 'percent'}',
      firstValue: d(f['value'], 0),
      firstMax: d(f['max'], 0),
      firstMin: d(f['min_subtotal'], 0),
    );
  }

  /// "10%" or "20 AED", for the first-order banner.
  String firstLabel(String aed) => firstType == 'fixed' ? '${_n(firstValue)} $aed' : '${_n(firstValue)}%';
  static String _n(double v) => v == v.roundToDouble() ? v.toInt().toString() : v.toString();

  double firstDiscount(double subtotal, bool eligible) {
    if (!firstOn || !eligible || firstValue <= 0 || subtotal < firstMin) return 0;
    var d = firstType == 'fixed' ? firstValue : subtotal * firstValue / 100;
    if (firstType != 'fixed' && firstMax > 0 && d > firstMax) d = firstMax;
    return d > subtotal ? subtotal : (d * 100).roundToDouble() / 100;
  }

  /// Points that can be spent on this food amount, and what they are worth.
  (int, double) redeem(int balance, double food) {
    if (!pointsOn || pointValue <= 0 || balance < minRedeem) return (0, 0);
    final cap = (food * maxPercent / 100 / pointValue + 1e-9).floor();
    final pts = balance < cap ? balance : cap;
    if (pts < minRedeem) return (0, 0);
    return (pts, (pts * pointValue * 100).roundToDouble() / 100);
  }

  int earnFor(double paid) => pointsOn ? (paid * earnPerAed).floor() : 0;
}

class PlacedOrder {
  final String code;
  final String status;
  final String paymentStatus;
  final double total;
  /// Stripe or WhatsApp link to open; null for cash orders.
  final String? redirect;
  PlacedOrder(this.code, this.status, this.paymentStatus, this.total, this.redirect);
}

/// A signed-in customer (phone is shown as 050 123 4567).
class Customer {
  final int id;
  final String phone;
  final String? name;
  final String? address;
  final int? branchId;
  final int ordersCount;
  /// Saved map pin (lat, lng) from the last delivery, if any.
  final (double, double)? location;
  final int? areaId;
  final int points;
  /// No order has gone through yet, so the first-order discount applies.
  final bool firstOrder;
  Customer(this.id, this.phone, this.name, this.address, this.branchId, this.ordersCount, [this.location, this.areaId, this.points = 0, this.firstOrder = false]);

  factory Customer.fromJson(Map j) => Customer(
        (j['id'] as num).toInt(),
        j['phone'] as String,
        j['name'] as String?,
        j['address'] as String?,
        (j['branch_id'] as num?)?.toInt(),
        (j['orders_count'] as num?)?.toInt() ?? 0,
        j['location'] is Map ? ((j['location']['lat'] as num).toDouble(), (j['location']['lng'] as num).toDouble()) : null,
        (j['area_id'] as num?)?.toInt(),
        (j['points'] as num?)?.toInt() ?? 0,
        j['first_order'] == true,
      );

  Map<String, dynamic> toJson() => {
        'area_id': areaId, 'points': points, 'first_order': firstOrder,
        'id': id, 'phone': phone, 'name': name, 'address': address, 'branch_id': branchId, 'orders_count': ordersCount,
        'location': location == null ? null : {'lat': location!.$1, 'lng': location!.$2},
      };
}

/// Where the customer wants the order: a map pin, an area from the list, or pickup at a branch.
class DeliveryPlace {
  final String kind; // pin | area | pickup
  final double? lat;
  final double? lng;
  final int? areaId;
  final int? branchId;
  /// The street and district of a map pin ("الشهامة الجديدة، شارع 12"), looked up from the phone's map service.
  final String? label;
  const DeliveryPlace.pin(double this.lat, double this.lng, [this.label]) : kind = 'pin', areaId = null, branchId = null;
  const DeliveryPlace.area(int this.areaId) : kind = 'area', lat = null, lng = null, branchId = null, label = null;
  const DeliveryPlace.pickup(int this.branchId) : kind = 'pickup', lat = null, lng = null, areaId = null, label = null;
  const DeliveryPlace._(this.kind, this.lat, this.lng, this.areaId, this.branchId, [this.label]);

  factory DeliveryPlace.fromJson(Map j) => DeliveryPlace._(
        j['kind'] as String,
        (j['lat'] as num?)?.toDouble(),
        (j['lng'] as num?)?.toDouble(),
        (j['area_id'] as num?)?.toInt(),
        (j['branch_id'] as num?)?.toInt(),
        j['label'] as String?,
      );

  Map<String, dynamic> toJson() => {'kind': kind, 'lat': lat, 'lng': lng, 'area_id': areaId, 'branch_id': branchId, 'label': label};
}
