import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';

class RecordedRequest {
  RecordedRequest(this.method, this.path, this.query, this.body, this.headers);
  final String method;
  final String path;
  final Map<String, dynamic> query;
  final Object? body;
  final Map<String, dynamic> headers;
}

/// Mock HTTP klijent: rute su `"METHOD /path"` -> (status, json).
class MockAdapter implements HttpClientAdapter {
  MockAdapter(this.routes);

  final Map<String, (int, Object?)> routes;
  final List<RecordedRequest> requests = [];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    requests.add(RecordedRequest(options.method, options.path, options.queryParameters, options.data, options.headers));
    final hit = routes['${options.method} ${options.path}'];
    if (hit == null) {
      return ResponseBody.fromString('{"message":"nope"}', 404, headers: {Headers.contentTypeHeader: ['application/json']});
    }
    return ResponseBody.fromString(jsonEncode(hit.$2), hit.$1, headers: {
      Headers.contentTypeHeader: ['application/json'],
    });
  }

  @override
  void close({bool force = false}) {}
}

Dio mockDio(MockAdapter adapter) => Dio(BaseOptions(baseUrl: 'https://t.test'))..httpClientAdapter = adapter;
