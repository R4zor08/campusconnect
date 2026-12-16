import "package:flutter/material.dart";
import "../features/students/presentation/screens/student_list_screen.dart";
import "../services/api_service.dart";
import "../services/auth_service.dart";
import "announcements_screen.dart";
import "chatbot_screen.dart";
import "events_screen.dart";
import "notifications_screen.dart";
import "profile_screen.dart";
import "schedule_screen.dart";

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  int _currentIndex = 0;
  int _unreadCount = 0;
  bool _isStaff = false;
  bool _roleLoaded = false;

  @override
  void initState() {
    super.initState();
    _loadUnreadCount();
    _loadRole();
  }

  Future<void> _loadRole() async {
    final staff = await AuthService().isStaff();
    if (!mounted) return;
    setState(() {
      _isStaff = staff;
      _roleLoaded = true;
    });
  }

  Future<void> _loadUnreadCount() async {
    try {
      final result = await ApiService().getNotifications();
      if (!mounted) return;
      setState(() {
        _unreadCount = result["unread_count"] as int? ?? 0;
      });
    } catch (_) {}
  }

  void _onNotificationReadCallback() {
    setState(() {
      _unreadCount = (_unreadCount - 1).clamp(0, 999);
    });
  }

  int get _alertsIndex => 4;

  @override
  Widget build(BuildContext context) {
    if (!_roleLoaded) {
      return const Scaffold(
        body: Center(child: CircularProgressIndicator()),
      );
    }

    final screens = <Widget>[
      const AnnouncementsScreen(),
      const EventsScreen(),
      const ScheduleScreen(),
      const ChatbotScreen(),
      NotificationsScreen(onNotificationRead: _onNotificationReadCallback),
      if (_isStaff) const StudentListScreen(),
      const ProfileScreen(),
    ];

    return Scaffold(
      body: IndexedStack(
        index: _currentIndex.clamp(0, screens.length - 1),
        children: screens,
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _currentIndex.clamp(0, _destinations.length - 1),
        onDestinationSelected: (index) {
          setState(() => _currentIndex = index);
          if (index == _alertsIndex) {
            _loadUnreadCount();
          }
        },
        destinations: _destinations,
      ),
    );
  }

  List<NavigationDestination> get _destinations => [
        const NavigationDestination(
          icon: Icon(Icons.campaign_outlined),
          selectedIcon: Icon(Icons.campaign),
          label: "Announce",
        ),
        const NavigationDestination(
          icon: Icon(Icons.event_outlined),
          selectedIcon: Icon(Icons.event),
          label: "Events",
        ),
        const NavigationDestination(
          icon: Icon(Icons.calendar_month_outlined),
          selectedIcon: Icon(Icons.calendar_month),
          label: "Schedule",
        ),
        const NavigationDestination(
          icon: Icon(Icons.chat_bubble_outline),
          selectedIcon: Icon(Icons.chat_bubble),
          label: "Chat",
        ),
        NavigationDestination(
          icon: Badge(
            isLabelVisible: _unreadCount > 0,
            label: Text("$_unreadCount"),
            child: const Icon(Icons.notifications_outlined),
          ),
          selectedIcon: Badge(
            isLabelVisible: _unreadCount > 0,
            label: Text("$_unreadCount"),
            child: const Icon(Icons.notifications),
          ),
          label: "Alerts",
        ),
        if (_isStaff)
          const NavigationDestination(
            icon: Icon(Icons.groups_outlined),
            selectedIcon: Icon(Icons.groups),
            label: "Students",
          ),
        const NavigationDestination(
          icon: Icon(Icons.person_outline),
          selectedIcon: Icon(Icons.person),
          label: 'Profile',
        ),
      ];
}