import 'package:material_ui/material_ui.dart';

import '../app_state.dart';
import '../strings.dart';
import '../theme.dart';

/// Terms, refund policy or payment policy, as the owner wrote them in Admin > Pages.
/// Lines starting with "•" are list items; a short first line followed by more lines is a heading.
class PolicyScreen extends StatefulWidget {
  final String slug;
  final String title;
  const PolicyScreen({super.key, required this.slug, required this.title});

  static void open(BuildContext context, String slug, String title) =>
      Navigator.of(context).push(MaterialPageRoute(builder: (_) => PolicyScreen(slug: slug, title: title)));

  @override
  State<PolicyScreen> createState() => _PolicyScreenState();
}

class _PolicyScreenState extends State<PolicyScreen> {
  Map<String, dynamic>? _page;
  String? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_page == null && _error == null) _load();
  }

  Future<void> _load() async {
    final s = AppScope.read(context);
    try {
      final pages = await s.api.pages(s.lang);
      final p = pages.firstWhere((p) => p['slug'] == widget.slug, orElse: () => <String, dynamic>{});
      if (mounted) setState(() => _page = p);
    } catch (e) {
      if (mounted) setState(() => _error = '$e');
    }
  }

  @override
  Widget build(BuildContext context) {
    final l = AppScope.of(context).lang;
    final p = _page;
    return Scaffold(
      appBar: AppBar(title: Text(p?['title'] as String? ?? widget.title)),
      body: p == null
          ? Center(
              child: _error == null
                  ? const CircularProgressIndicator(color: Brand.gold)
                  : Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(mainAxisSize: MainAxisSize.min, children: [
                        Text(tr('load_error', l), textAlign: TextAlign.center),
                        TextButton(onPressed: () => setState(() { _error = null; _load(); }), child: Text(tr('retry', l))),
                      ]),
                    ))
          : ListView(padding: const EdgeInsets.fromLTRB(20, 16, 20, 32), children: _blocks('${p['body'] ?? ''}')),
    );
  }

  List<Widget> _blocks(String body) {
    final out = <Widget>[];
    for (final para in body.trim().split(RegExp(r'\n\s*\n'))) {
      final lines = para.split('\n').map((e) => e.trim()).where((e) => e.isNotEmpty).toList();
      if (lines.isEmpty) continue;
      if (lines.length > 1 && !lines.first.startsWith('•')) {
        out.add(Padding(
          padding: const EdgeInsets.only(top: 14, bottom: 6),
          child: Text(lines.removeAt(0), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 17, color: Brand.brown)),
        ));
      }
      for (final line in lines) {
        final item = line.startsWith('•');
        out.add(Padding(
          padding: const EdgeInsets.symmetric(vertical: 4),
          child: item
              ? Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Padding(padding: EdgeInsets.only(top: 9), child: CircleAvatar(radius: 3, backgroundColor: Brand.gold2)),
                  const SizedBox(width: 10),
                  Expanded(child: Text(line.substring(1).trim(), style: const TextStyle(height: 1.6))),
                ])
              : Text(line, style: const TextStyle(height: 1.6)),
        ));
      }
    }
    return out;
  }
}
