from fastapi import APIRouter
from app.api.v1.endpoints import moodle_auth, events, interventions, analytics, sessions, quizzes

api_router = APIRouter(prefix="/api/v1")

api_router.include_router(moodle_auth.router, prefix="/moodle/auth", tags=["Moodle Auth & SSO"])
api_router.include_router(events.router, prefix="/events", tags=["Event Ingest & ML"])
api_router.include_router(interventions.router, prefix="/interventions", tags=["Active Recall Interventions"])
api_router.include_router(sessions.router, prefix="/sessions", tags=["Session Lifecycle"])
api_router.include_router(analytics.router, prefix="/analytics", tags=["Teacher Analytics Dashboard"])
api_router.include_router(quizzes.router, prefix="/activities", tags=["Custom Activity Quizzes"])
