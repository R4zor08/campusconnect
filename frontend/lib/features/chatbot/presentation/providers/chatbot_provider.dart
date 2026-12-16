import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../../services/api_service.dart';

class ChatMessage {
  final String text;
  final bool isUser;
  final DateTime? at;

  const ChatMessage({required this.text, required this.isUser, this.at});
}

class ChatbotState {
  final List<ChatMessage> messages;
  final bool isLoading;
  final bool isSending;
  final String? error;
  final String? conversationId;
  final List<String> suggestions;

  const ChatbotState({
    this.messages = const [],
    this.isLoading = false,
    this.isSending = false,
    this.error,
    this.conversationId,
    this.suggestions = const [],
  });

  ChatbotState copyWith({
    List<ChatMessage>? messages,
    bool? isLoading,
    bool? isSending,
    String? error,
    String? conversationId,
    List<String>? suggestions,
  }) =>
      ChatbotState(
        messages: messages ?? this.messages,
        isLoading: isLoading ?? this.isLoading,
        isSending: isSending ?? this.isSending,
        error: error,
        conversationId: conversationId ?? this.conversationId,
        suggestions: suggestions ?? this.suggestions,
      );
}

class ChatbotNotifier extends AutoDisposeNotifier<ChatbotState> {
  @override
  ChatbotState build() {
    Future.microtask(loadHistory);
    return const ChatbotState(isLoading: true);
  }

  String _dioMessage(DioException e) {
    if (e.type == DioExceptionType.connectionError) {
      return 'No internet connection. Check your WiFi.';
    }
    return e.response?.data?['message']?.toString() ??
        e.message ??
        'Request failed.';
  }

  Future<void> loadHistory() async {
    state = state.copyWith(isLoading: true, error: null);
    try {
      final rows = await ApiService().getChatbotHistory();
      rows.sort((a, b) {
        final at = a['created_at']?.toString() ?? '';
        final bt = b['created_at']?.toString() ?? '';
        return at.compareTo(bt);
      });
      final messages = <ChatMessage>[];
      String? convId;
      for (final row in rows) {
        convId ??= row['conversation_id']?.toString();
        final userMsg = row['message']?.toString();
        final botMsg = row['response']?.toString();
        final at = DateTime.tryParse(row['created_at']?.toString() ?? '');
        if (userMsg != null && userMsg.isNotEmpty) {
          messages.add(ChatMessage(text: userMsg, isUser: true, at: at));
        }
        if (botMsg != null && botMsg.isNotEmpty) {
          messages.add(ChatMessage(text: botMsg, isUser: false, at: at));
        }
      }
      state = state.copyWith(
        messages: messages,
        isLoading: false,
        conversationId: convId,
      );
    } on DioException catch (e) {
      state = state.copyWith(isLoading: false, error: _dioMessage(e));
    } catch (e) {
      state = state.copyWith(isLoading: false, error: e.toString());
    }
  }

  Future<void> send(String text) async {
    final trimmed = text.trim();
    if (trimmed.isEmpty || state.isSending) return;

    state = state.copyWith(
      isSending: true,
      error: null,
      messages: [
        ...state.messages,
        ChatMessage(text: trimmed, isUser: true, at: DateTime.now()),
      ],
    );

    try {
      final data = await ApiService().sendChatbotMessage(
        message: trimmed,
        conversationId: state.conversationId,
      );
      final reply = data['bot_response']?.toString() ?? 'No response.';
      final suggestions = (data['suggestions'] as List?)
              ?.map((s) => s.toString())
              .toList() ??
          const <String>[];
      state = state.copyWith(
        isSending: false,
        conversationId: data['conversation_id']?.toString() ?? state.conversationId,
        suggestions: suggestions,
        messages: [
          ...state.messages,
          ChatMessage(text: reply, isUser: false, at: DateTime.now()),
        ],
      );
    } on DioException catch (e) {
      state = state.copyWith(isSending: false, error: _dioMessage(e));
    } catch (e) {
      state = state.copyWith(isSending: false, error: e.toString());
    }
  }
}

final chatbotProvider =
    AutoDisposeNotifierProvider<ChatbotNotifier, ChatbotState>(
  ChatbotNotifier.new,
);