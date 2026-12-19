/// Rotate bounded deletion checks through all loaded history, including pages
/// older than the latest 50 messages, without discarding the reader's history.
class MessageSyncBatch {
  int _offset = 0;
  List<int> next(List<int> ids) {
    if (ids.isEmpty) {
      _offset = 0;
      return const [];
    }
    _offset %= ids.length;
    final batch = ids.skip(_offset).take(500).toList();
    _offset = (_offset + batch.length) % ids.length;
    return batch;
  }
}
