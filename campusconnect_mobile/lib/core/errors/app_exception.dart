sealed class AppException implements Exception {
  final String message;
  const AppException(this.message);

  @override
  String toString() => message;
}

/// 4xx client errors (validation, not found, unauthorized)
class ClientException extends AppException {
  final int statusCode;
  final Map<String, dynamic>? errors; // Laravel validation errors
  const ClientException(super.message, this.statusCode, {this.errors});
}

/// 5xx server errors
class ServerException extends AppException {
  const ServerException(super.message);
}

/// No internet / timeout
class NetworkException extends AppException {
  const NetworkException(super.message);
}

/// Anything else
class UnknownException extends AppException {
  const UnknownException(super.message);
}
