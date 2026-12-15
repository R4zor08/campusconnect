import urllib.request
import json

def run_tests():
    login_req = urllib.request.Request(
        'http://127.0.0.1:8000/api/v1/auth/login',
        data=json.dumps({'email': 'student@university.edu', 'password': 'password123'}).encode('utf-8'),
        headers={'Content-Type': 'application/json', 'Accept': 'application/json'}
    )
    with urllib.request.urlopen(login_req) as resp:
        res = json.loads(resp.read().decode('utf-8'))
        token = res['data']['token']
        print(f"[OK] Token obtained: {token[:20]}...")

    headers = {'Authorization': f'Bearer {token}', 'Accept': 'application/json'}

    # Announcements
    req = urllib.request.Request('http://127.0.0.1:8000/api/v1/announcements', headers=headers)
    with urllib.request.urlopen(req) as resp:
        data = json.loads(resp.read().decode('utf-8'))
        items = data.get('data', [])
        print(f"[OK] Announcements count: {len(items)} (First: {items[0]['title'] if items else 'None'})")

    # Events
    req = urllib.request.Request('http://127.0.0.1:8000/api/v1/events', headers=headers)
    with urllib.request.urlopen(req) as resp:
        data = json.loads(resp.read().decode('utf-8'))
        items = data.get('data', [])
        print(f"[OK] Events count: {len(items)} (First: {items[0]['title'] if items else 'None'})")

    # Schedules
    req = urllib.request.Request('http://127.0.0.1:8000/api/v1/schedules', headers=headers)
    with urllib.request.urlopen(req) as resp:
        data = json.loads(resp.read().decode('utf-8'))
        sched = data.get('data', {})
        print(f"[OK] Schedule days: {len(sched.get('weekly_schedule', []))} | Student: {sched.get('student', {}).get('name')} | Total Units: {sched.get('summary', {}).get('total_units')}")

    # Notifications
    req = urllib.request.Request('http://127.0.0.1:8000/api/v1/notifications', headers=headers)
    with urllib.request.urlopen(req) as resp:
        data = json.loads(resp.read().decode('utf-8'))
        notifs = data.get('data', {})
        print(f"[OK] Notifications count: {len(notifs.get('notifications', []))} | Unread: {notifs.get('unread_count')}")

    print("\n>>> ALL API VERIFICATION TESTS COMPLETED SUCCESSFULLY! <<<")

if __name__ == '__main__':
    run_tests()
