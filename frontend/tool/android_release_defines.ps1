# Shared dart-defines for CampusConnect Android releases.
# Dot-source from build scripts. Does not print secrets beyond synthetic demo emails.

$script:CcApiBase = "https://campusconnect-api-wjga.onrender.com/api/v1"

$script:CcDemoDefines = @(
  "--dart-define=BASE_URL=$CcApiBase",
  "--dart-define=DEMO_MODE=true",
  "--dart-define=DEMO_STUDENT_EMAIL=demo.student@campusconnect.test",
  "--dart-define=DEMO_STUDENT_PASSWORD=DemoStudent!2026",
  "--dart-define=DEMO_FACULTY_EMAIL=demo.faculty@campusconnect.test",
  "--dart-define=DEMO_FACULTY_PASSWORD=DemoFaculty!2026",
  "--dart-define=DEMO_ADMIN_EMAIL=demo.admin@campusconnect.test",
  "--dart-define=DEMO_ADMIN_PASSWORD=DemoAdmin!2026"
)

$script:CcProductionDefines = @(
  "--dart-define=BASE_URL=$CcApiBase",
  "--dart-define=DEMO_MODE=false"
)
