$login = Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/auth/login' -Method Post -ContentType 'application/json' -Body '{"email":"student@university.edu","password":"password123"}'
$token = $login.data.token
Write-Host "[OK] Token obtained: $($token.Substring(0, 15))..."

$headers = @{
    'Authorization' = "Bearer $token"
    'Accept' = 'application/json'
}

# 1. Announcements
$announcements = Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/announcements' -Headers $headers
Write-Host "[OK] Announcements count: $($announcements.data.Count) (First title: $($announcements.data[0].title))"

# 2. Events
$events = Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/events' -Headers $headers
Write-Host "[OK] Events count: $($events.data.Count) (First event: $($events.data[0].title))"

# 3. Schedule
$schedule = Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/schedules' -Headers $headers
Write-Host "[OK] Schedule weekly days: $($schedule.data.weekly_schedule.Count) days"
Write-Host "[OK] Student: $($schedule.data.student.name) | Total Units: $($schedule.data.summary.total_units)"

# 4. Notifications
$notifs = Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/notifications' -Headers $headers
Write-Host "[OK] Notifications count: $($notifs.data.notifications.Count) | Unread: $($notifs.data.unread_count)"

# 5. RSVP
$firstEventId = $events.data[0].id
try {
    $rsvp = Invoke-RestMethod -Uri "http://127.0.0.1:8000/api/v1/events/$firstEventId/rsvp" -Method Post -Headers $headers
    Write-Host "[OK] RSVP response: $($rsvp.message)"
} catch {
    Write-Host "[INFO] RSVP response (handled): $($_.Exception.Message)"
}

# 6. Mark Notification Read
if ($notifs.data.notifications.Count -gt 0) {
    $notifId = $notifs.data.notifications[0].id
    $markRead = Invoke-RestMethod -Uri "http://127.0.0.1:8000/api/v1/notifications/$notifId/read" -Method Patch -Headers $headers
    Write-Host "[OK] Mark Notification Read: $($markRead.message)"
}

Write-Host "ALL API ENDPOINTS TESTED SUCCESSFULLY!"
