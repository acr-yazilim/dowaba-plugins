/// Oturum düşünce yeni bilet alma sınırı: kısa sürede sonsuz döngüye girmeyi önler.
/// Varsayılan: 60 saniyede en çok 3 yenileme.
class RenewalPolicy {
  RenewalPolicy({this.maxRenewals = 3, this.window = const Duration(seconds: 60), DateTime Function()? clock})
      : _clock = clock ?? DateTime.now;

  final int maxRenewals;
  final Duration window;
  final DateTime Function() _clock;
  final List<DateTime> _history = [];

  /// Yenilemeye izin varsa kaydeder ve true döner.
  bool tryRenew() {
    final now = _clock();
    _history.removeWhere((t) => now.difference(t) > window);
    if (_history.length >= maxRenewals) return false;
    _history.add(now);
    return true;
  }

  void reset() => _history.clear();
}
