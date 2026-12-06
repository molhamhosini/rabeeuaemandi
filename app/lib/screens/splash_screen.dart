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
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 3600))
    ..addStatusListener((s) {
      if (s == AnimationStatus.completed) _finish();
    })
    ..forward();
  bool _done = false;

  // each part plays in its own slice of the timeline
  late final _ring = CurvedAnimation(parent: _c, curve: const Interval(0, .30, curve: Curves.easeInOutCubic));
  late final _logo = CurvedAnimation(parent: _c, curve: const Interval(.06, .32, curve: Curves.easeOutBack));
  late final _name = CurvedAnimation(parent: _c, curve: const Interval(.26, .48, curve: Curves.easeOut));
  late final _line = CurvedAnimation(parent: _c, curve: const Interval(.36, .56, curve: Curves.easeOut));
  late final _dish = CurvedAnimation(parent: _c, curve: const Interval(.30, .62, curve: Curves.easeOutCubic));
  late final _chef = CurvedAnimation(parent: _c, curve: const Interval(.50, .74, curve: Curves.elasticOut));
  late final _steam = CurvedAnimation(parent: _c, curve: const Interval(.60, .80, curve: Curves.easeOut));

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
    final dishW = math.min(size.width * .98, 620.0);
    final dishH = dishW * 440 / 1200; // the photo is 1200 x 440
    final dishBottom = size.height * .13; // raised a little from the bottom edge
    final chefW = math.min(size.width * .5, 280.0);
    final chefH = chefW * 1.2;
    final t = _c.value;
    // after popping up the cook waves his ladle three times and blinks once
    final wave = t < .62 ? 0.0 : math.sin((t - .62) / .38 * math.pi * 6);
    final blink = (t > .84 && t < .88) ? 1.0 : 0.0;
    return Scaffold(
      backgroundColor: Brand.night,
      body: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: _finish,
        child: AnimatedBuilder(
          animation: _c,
          builder: (context, _) => Stack(fit: StackFit.expand, children: [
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
                    gradient: RadialGradient(colors: [Color(0xAA9A6E3B), Color(0x332A1C11), Color(0x002A1C11)], stops: [0, .55, 1]),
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
              child: Column(children: [
                SizedBox(height: size.height * .11),
                SizedBox(
                  width: 196,
                  height: 196,
                  child: CustomPaint(
                    painter: _RingPainter(_ring.value),
                    child: Center(
                      child: Opacity(
                        opacity: _logo.value.clamp(0.0, 1.0),
                        child: Transform.scale(
                          scale: .6 + .4 * _logo.value,
                          child: Container(
                            width: 164,
                            height: 164,
                            padding: const EdgeInsets.all(4),
                            decoration: const BoxDecoration(color: Brand.cream, shape: BoxShape.circle, boxShadow: [
                              BoxShadow(color: Color(0x66000000), blurRadius: 24, offset: Offset(0, 10)),
                            ]),
                            child: Image.asset('assets/images/logo.png'),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 26),
                _fadeUp(
                  _name.value,
                  const Text('ربيع الإمارات للمندي',
                      textDirection: TextDirection.rtl,
                      style: TextStyle(fontFamily: 'ReemKufi', fontSize: 30, color: Brand.goldLight, height: 1.2)),
                ),
                const SizedBox(height: 10),
                _fadeUp(
                  _line.value,
                  Row(mainAxisSize: MainAxisSize.min, children: [
                    _rule(),
                    const Padding(
                      padding: EdgeInsets.symmetric(horizontal: 12),
                      child: Text('مندي · مظبي · ذبائح',
                          textDirection: TextDirection.rtl,
                          style: TextStyle(fontFamily: 'Tajawal', fontSize: 15, color: Color(0xCCF5E6C4), letterSpacing: .5)),
                    ),
                    _rule(),
                  ]),
                ),
                const Spacer(),
              ]),
            ),
            // the cook pops up from behind the dish, standing to its right
            Positioned(
              left: size.width * .5 - chefW * .12,
              width: chefW,
              height: chefH,
              bottom: dishBottom + dishH * .42 - chefH * .35 * (1 - _chef.value.clamp(0.0, 1.2)),
              child: Opacity(
                opacity: (_chef.value * 3).clamp(0.0, 1.0),
                child: CustomPaint(painter: ChefPainter(wave: wave, blink: blink)),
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
          ]),
        ),
      ),
    );
  }

  static Widget _rule() => Container(width: 26, height: 1.2, color: const Color(0x99D9B27C));

  static Widget _fadeUp(double t, Widget child) =>
      Opacity(opacity: t.clamp(0.0, 1.0), child: Transform.translate(offset: Offset(0, 14 * (1 - t)), child: child));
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
    canvas.drawArc(o, -math.pi / 2, 2 * math.pi * (t * t), false,
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1
          ..color = const Color(0x66D9B27C));
  }

  @override
  bool shouldRepaint(_RingPainter old) => old.t != t;
}
