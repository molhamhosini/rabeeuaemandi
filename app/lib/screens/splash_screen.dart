import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../theme.dart';
import 'chef_painter.dart';

/// First thing people see, about 3.6 seconds: on the dark brown of the brand, a gold ring draws
/// itself around the logo, the name and a short line fade in, the mansaf rises into view on a warm
/// glow, and a cartoon cook pops up behind it, waving his ladle while steam rises.
/// [onDone] is called when the animation ends (a tap skips it).
class SplashScreen extends StatefulWidget {
  final VoidCallback? onDone;
  const SplashScreen({super.key, this.onDone});

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 4000))
    ..addStatusListener((s) {
      if (s == AnimationStatus.completed) _finish();
    })
    ..value = _previewT == null ? 0 : double.parse(_previewT!);
  bool _done = false;
  // build-time preview: --dart-define=SPLASH_T=0.7 freezes the splash at that point for screenshots
  static const String? _previewT = bool.hasEnvironment('SPLASH_T') ? String.fromEnvironment('SPLASH_T') : null;

  // each part plays in its own slice of the timeline
  late final _ring = CurvedAnimation(
    parent: _c,
    curve: const Interval(0, .30, curve: Curves.easeInOutCubic),
  );
  late final _logo = CurvedAnimation(
    parent: _c,
    curve: const Interval(.06, .32, curve: Curves.easeOutBack),
  );
  late final _name = CurvedAnimation(
    parent: _c,
    curve: const Interval(.26, .48, curve: Curves.easeOut),
  );
  late final _line = CurvedAnimation(
    parent: _c,
    curve: const Interval(.36, .56, curve: Curves.easeOut),
  );
  late final _dish = CurvedAnimation(
    parent: _c,
    curve: const Interval(.30, .62, curve: Curves.easeOutCubic),
  );
  late final _chef = CurvedAnimation(
    parent: _c,
    curve: const Interval(.50, .74, curve: Curves.elasticOut),
  );
  late final _steam = CurvedAnimation(
    parent: _c,
    curve: const Interval(.60, .80, curve: Curves.easeOut),
  );
  @override
  void initState() {
    super.initState();
    if (_previewT == null) _c.forward();
  }

  late final _pattern = CurvedAnimation(
    parent: _c,
    curve: const Interval(0, .40, curve: Curves.easeOut),
  );
  late final _shine = CurvedAnimation(
    parent: _c,
    curve: const Interval(.32, .50, curve: Curves.easeInOut),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    precacheImage(const AssetImage('assets/images/splash-mansaf.webp'), context);
  }

  void _finish() {
    if (_done || !mounted) return;
    _done = true;
    widget.onDone?.call();
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.of(context).size;
    // short phones (e.g. 360x640): smaller logo and dish, so the cook fits under the name
    final compact = size.height < 760;
    final logoBox = compact ? 146.0 : 196.0;
    final topGap = size.height * (compact ? .045 : .11);
    final dishW = math.min(size.width * (compact ? .86 : .98), 620.0);
    final dishH = dishW * 440 / 1200; // the photo is 1200 x 440
    final dishBottom = size.height * (compact ? .07 : .13); // raised a little from the bottom edge
    // the cook must stay below the name and the tagline, so on short phones he is drawn smaller
    final textBottom = MediaQuery.of(context).padding.top + topGap + logoBox + (compact ? 16 : 26) + 36 + 10 + 22 + 14;
    final room = size.height - textBottom - dishBottom - dishH * .5;
    final chefW = math.max(70.0, math.min(math.min(size.width * .6, 340.0), room / (1.2 * .74)));
    final chefH = chefW * 1.2;
    final t = _c.value;
    // after popping up the cook waves his ladle three times and blinks once
    final wave = t < .62 ? 0.0 : math.sin((t - .62) / .38 * math.pi * 6);
    final blink = (t > .84 && t < .88) ? 1.0 : 0.0;
    // the whole screen fades out softly at the end instead of cutting to the app
    final fadeOut = t < .93 ? 1.0 : (1 - (t - .93) / .07).clamp(0.0, 1.0);
    return Scaffold(
      backgroundColor: Brand.night,
      body: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: _finish,
        child: AnimatedBuilder(
          animation: _c,
          builder: (context, _) => Opacity(
            opacity: fadeOut,
            child: Stack(
              fit: StackFit.expand,
              children: [
                // faint gold Arabic star pattern over the whole background
                Positioned.fill(
                  child: IgnorePointer(child: CustomPaint(painter: _PatternPainter(_pattern.value))),
                ),
                // warm light that grows behind the dish
                Positioned(
                  left: -size.width * .4,
                  right: -size.width * .4,
                  bottom: -size.height * .18,
                  height: size.height * .62,
                  child: Opacity(
                    opacity: _dish.value,
                    child: const DecoratedBox(
                      decoration: BoxDecoration(
                        gradient: RadialGradient(colors: [Color(0xDDB8844A), Color(0x55704A26), Color(0x002A1C11)], stops: [0, .5, 1]),
                      ),
                    ),
                  ),
                ),
                // a soft glow at the top behind the logo
                const Positioned(
                  top: -120,
                  left: -80,
                  right: -80,
                  height: 520,
                  child: DecoratedBox(
                    decoration: BoxDecoration(gradient: RadialGradient(colors: [Color(0x554A3220), Color(0x002A1C11)])),
                  ),
                ),
                SafeArea(
                  child: Column(
                    children: [
                      SizedBox(height: topGap),
                      SizedBox(
                        width: logoBox,
                        height: logoBox,
                        child: CustomPaint(
                          painter: _RingPainter(_ring.value),
                          child: Center(
                            child: Opacity(
                              opacity: _logo.value.clamp(0.0, 1.0),
                              child: Transform.scale(
                                scale: .6 + .4 * _logo.value,
                                child: Container(
                                  width: logoBox - 32,
                                  height: logoBox - 32,
                                  padding: const EdgeInsets.all(4),
                                  decoration: const BoxDecoration(
                                    color: Brand.cream,
                                    shape: BoxShape.circle,
                                    boxShadow: [BoxShadow(color: Color(0x66000000), blurRadius: 24, offset: Offset(0, 10))],
                                  ),
                                  child: ClipOval(
                                    child: Stack(
                                      fit: StackFit.expand,
                                      children: [
                                        Image.asset('assets/images/logo.png'),
                                        // a band of light sweeps across the logo once
                                        if (_shine.value > 0 && _shine.value < 1)
                                          FractionalTranslation(
                                            translation: Offset(-1.2 + 2.4 * _shine.value, 0),
                                            child: Transform.rotate(
                                              angle: .45,
                                              child: const DecoratedBox(
                                                decoration: BoxDecoration(
                                                  gradient: LinearGradient(
                                                    colors: [Color(0x00F3D9A0), Color(0x88F3D9A0), Color(0x00F3D9A0)],
                                                    stops: [.35, .5, .65],
                                                  ),
                                                ),
                                              ),
                                            ),
                                          ),
                                      ],
                                    ),
                                  ),
                                ),
                              ),
                            ),
                          ),
                        ),
                      ),
                      SizedBox(height: compact ? 16 : 26),
                      _fadeUp(
                        _name.value,
                        const Text(
                          'ربيع الإمارات للمندي',
                          textDirection: TextDirection.rtl,
                          style: TextStyle(fontFamily: 'ReemKufi', fontSize: 30, color: Brand.goldLight, height: 1.2),
                        ),
                      ),
                      const SizedBox(height: 10),
                      _fadeUp(
                        _line.value,
                        Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            _rule(),
                            const Padding(
                              padding: EdgeInsets.symmetric(horizontal: 12),
                              child: Text(
                                'مندي · مظبي · ذبائح',
                                textDirection: TextDirection.rtl,
                                style: TextStyle(fontFamily: 'Tajawal', fontSize: 15, color: Color(0xCCF5E6C4), letterSpacing: .5),
                              ),
                            ),
                            _rule(),
                          ],
                        ),
                      ),
                      const Spacer(),
                    ],
                  ),
                ),
                // the cook pops up from behind the dish, standing to its right
                Positioned(
                  left: size.width * .5 - chefW * .16,
                  width: chefW,
                  height: chefH,
                  bottom: dishBottom + dishH * .5 - chefH * .35 * (1 - _chef.value.clamp(0.0, 1.2)),
                  child: Opacity(
                    opacity: (_chef.value * 3).clamp(0.0, 1.0),
                    child: CustomPaint(
                      painter: ChefPainter(wave: wave, blink: blink),
                    ),
                  ),
                ),
                // the mansaf rises from below
                Positioned(
                  left: (size.width - dishW) / 2,
                  width: dishW,
                  bottom: dishBottom - 60 * (1 - _dish.value),
                  child: Opacity(
                    opacity: _dish.value.clamp(0.0, 1.0),
                    child: Transform.scale(
                      scale: .92 + .08 * _dish.value,
                      child: Image.asset('assets/images/splash-mansaf.webp', fit: BoxFit.contain),
                    ),
                  ),
                ),
                // steam over the rice
                Positioned(
                  left: (size.width - dishW) / 2 + dishW * .1,
                  width: dishW * .5,
                  bottom: dishBottom + dishH * .55,
                  height: dishH * 1.1,
                  child: IgnorePointer(child: CustomPaint(painter: SteamPainter((t * 2.4) % 1, _steam.value))),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  static Widget _rule() => Container(width: 26, height: 1.2, color: const Color(0x99D9B27C));

  static Widget _fadeUp(double t, Widget child) => Opacity(
    opacity: t.clamp(0.0, 1.0),
    child: Transform.translate(offset: Offset(0, 14 * (1 - t)), child: child),
  );
}

/// The gold ring around the logo, drawn clockwise from the top as [t] goes from 0 to 1.
class _RingPainter extends CustomPainter {
  final double t;
  _RingPainter(this.t);

  @override
  void paint(Canvas canvas, Size size) {
    if (t <= 0) return;
    final rect = Offset.zero & size;
    final r = rect.deflate(4);
    final p = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 2.4
      ..strokeCap = StrokeCap.round
      ..shader = const SweepGradient(colors: [Brand.goldLight, Brand.gold, Brand.goldLight]).createShader(r);
    canvas.drawArc(r, -math.pi / 2, 2 * math.pi * t, false, p);
    // a thinner outer ring follows a little behind
    final o = rect.inflate(6);
    canvas.drawArc(
      o,
      -math.pi / 2,
      2 * math.pi * (t * t),
      false,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1
        ..color = const Color(0x66D9B27C),
    );
  }

  @override
  bool shouldRepaint(_RingPainter old) => old.t != t;
}

/// A faint lattice of eight-pointed gold stars, the classic Arabic pattern, fading in with [t].
class _PatternPainter extends CustomPainter {
  final double t;
  _PatternPainter(this.t);

  @override
  void paint(Canvas canvas, Size size) {
    if (t <= 0) return;
    const cell = 54.0;
    final p = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1
      ..color = Color.fromRGBO(217, 178, 124, .09 * t);
    for (var y = -cell / 2; y < size.height + cell; y += cell) {
      for (var x = -cell / 2; x < size.width + cell; x += cell) {
        final c = Offset(x, y);
        // two overlapping squares make the star
        for (final a in const [0.0, math.pi / 4]) {
          final path = Path();
          for (var k = 0; k < 4; k++) {
            final ang = a + k * math.pi / 2 + math.pi / 4;
            final pt = c + Offset(math.cos(ang), math.sin(ang)) * cell * .36;
            k == 0 ? path.moveTo(pt.dx, pt.dy) : path.lineTo(pt.dx, pt.dy);
          }
          canvas.drawPath(path..close(), p);
        }
        // small diamond linking the stars
        final d = c + const Offset(cell / 2, cell / 2);
        canvas.drawPath(
          Path()
            ..moveTo(d.dx, d.dy - 6)
            ..lineTo(d.dx + 6, d.dy)
            ..lineTo(d.dx, d.dy + 6)
            ..lineTo(d.dx - 6, d.dy)
            ..close(),
          p,
        );
      }
    }
  }

  @override
  bool shouldRepaint(_PatternPainter old) => old.t != t;
}
