import 'dart:io' show Platform;

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:material_ui/material_ui.dart';
import 'package:webview_flutter/webview_flutter.dart';
import 'package:webview_flutter_android/webview_flutter_android.dart';
import 'package:webview_flutter_wkwebview/webview_flutter_wkwebview.dart';
import 'package:webview_windows/webview_windows.dart' as win;

import '../api.dart';
import '../strings.dart';

/// One of the system's own screens (cashier, kitchen, manager...) inside the app: the server
/// hands a short-lived link that signs this web view in as the same user. Android and iPhone
/// use the system web view, Windows uses WebView2 (part of Windows 10 and 11).
class WebScreen extends StatefulWidget {
  const WebScreen({super.key, required this.api, required this.screen, required this.title});
  final Api api;
  final String screen;
  final String title;

  @override
  State<WebScreen> createState() => _WebScreenState();
}

class _WebScreenState extends State<WebScreen> {
  static final bool _windows = !kIsWeb && Platform.isWindows;

  WebViewController? _web;
  win.WebviewController? _winWeb;
  String? _error;
  bool _ready = false;
  double _progress = 0;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _winWeb?.dispose();
    super.dispose();
  }

  /// Opens the screen with a fresh link (also after the web session ran out).
  Future<void> _load() async {
    setState(() {
      _error = null;
      _progress = 0;
    });
    try {
      final url = await widget.api.screenLink(widget.screen);
      if (_windows) {
        final c = _winWeb ?? win.WebviewController();
        if (_winWeb == null) {
          await c.initialize();
          c.loadingState.listen((s) {
            if (mounted) setState(() => _progress = s == win.LoadingState.loading ? 0.3 : 1);
          });
          _winWeb = c;
        }
        await c.loadUrl(url);
      } else {
        _web ??= _mobile();
        await _web!.loadRequest(Uri.parse(url));
      }
      if (mounted) setState(() => _ready = true);
    } on ApiError catch (e) {
      if (mounted) setState(() => _error = tr(e.reason == 'no_permission' ? 'no_permission' : 'no_server'));
    } catch (e) {
      if (mounted) setState(() => _error = tr('web_unavailable'));
    }
  }

  WebViewController _mobile() {
    final params = WebViewPlatform.instance is WebKitWebViewPlatform
        ? WebKitWebViewControllerCreationParams(allowsInlineMediaPlayback: true, mediaTypesRequiringUserAction: const <PlaybackMediaTypes>{})
        : const PlatformWebViewControllerCreationParams();
    final c = WebViewController.fromPlatformCreationParams(params)
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setNavigationDelegate(NavigationDelegate(
        onProgress: (p) {
          if (mounted) setState(() => _progress = p / 100);
        },
        onWebResourceError: (e) {
          if (e.isForMainFrame == true && mounted) {
            setState(() {
              _ready = false;
              _error = tr('no_server');
            });
          }
        },
      ));
    // The cashier's sounds play without a tap first.
    if (c.platform is AndroidWebViewController) (c.platform as AndroidWebViewController).setMediaPlaybackRequiresUserGesture(false);
    return c;
  }

  Future<void> _back() async {
    if (_web != null && _ready && await _web!.canGoBack()) return _web!.goBack();
    if (mounted) Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) _back();
      },
      child: Scaffold(
        appBar: AppBar(
          toolbarHeight: 46,
          title: Text(widget.title, style: const TextStyle(fontSize: 17)),
          leading: IconButton(tooltip: tr('home'), icon: const Icon(Icons.apps), onPressed: () => Navigator.of(context).pop()),
          actions: [IconButton(tooltip: tr('refresh'), icon: const Icon(Icons.refresh), onPressed: _load)],
          bottom: _progress < 1 && _error == null
              ? PreferredSize(preferredSize: const Size.fromHeight(2), child: LinearProgressIndicator(value: _progress == 0 ? null : _progress, minHeight: 2))
              : null,
        ),
        body: SafeArea(
          top: false,
          child: _error != null
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                      const Icon(Icons.cloud_off_outlined, size: 48),
                      const SizedBox(height: 12),
                      Text(_error!, textAlign: TextAlign.center),
                      const SizedBox(height: 12),
                      OutlinedButton(onPressed: _load, child: Text(tr('refresh'))),
                    ]),
                  ),
                )
              : _windows
                  ? (_winWeb != null && _winWeb!.value.isInitialized ? win.Webview(_winWeb!) : const Center(child: CircularProgressIndicator()))
                  : (_web != null ? WebViewWidget(controller: _web!) : const Center(child: CircularProgressIndicator())),
        ),
      ),
    );
  }
}
