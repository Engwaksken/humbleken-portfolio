import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Keeps the saved articles and projects on this phone. They are never sent
/// anywhere except to look the items up.
abstract class SavedStore {
  Future<List<String>> read();
  Future<void> write(List<String> keys);
}

class PreferencesSavedStore implements SavedStore {
  static const _key = 'saved_items';
  final _preferences = SharedPreferencesAsync();

  @override
  Future<List<String>> read() async {
    try {
      return await _preferences.getStringList(_key) ?? const [];
    } catch (_) {
      return const [];
    }
  }

  @override
  Future<void> write(List<String> keys) async {
    try {
      await _preferences.setStringList(_key, keys);
    } catch (_) {
      // Still saved until the app closes.
    }
  }
}

class MemorySavedStore implements SavedStore {
  List<String> keys = const [];

  @override
  Future<List<String>> read() async => keys;
  @override
  Future<void> write(List<String> keys) async => this.keys = keys;
}

/// Overridden in `main()` with the store on the phone.
final savedStoreProvider = Provider<SavedStore>((ref) => MemorySavedStore());

/// Saved keys read from storage before `runApp`; overridden in `main()`.
final initialSavedProvider = Provider<List<String>>((ref) => const []);

/// Keys of saved items, most recently saved first.
class SavedItems extends Notifier<List<String>> {
  /// The server looks up at most this many at once.
  static const max = 100;

  @override
  List<String> build() => ref.watch(initialSavedProvider);

  /// Returns true when the item is now saved.
  bool toggle(String key) {
    final save = !state.contains(key);
    state = save ? [key, ...state].take(max).toList() : state.where((k) => k != key).toList();
    ref.read(savedStoreProvider).write(state);
    return save;
  }
}

final savedItemsProvider = NotifierProvider<SavedItems, List<String>>(SavedItems.new);
