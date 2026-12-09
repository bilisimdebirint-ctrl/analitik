CREATE PROCEDURE IF NOT EXISTS analytics_delete_expired_data()
BEGIN
  DELETE FROM analytics_events WHERE created_at < NOW() - INTERVAL 365 DAY;
  DELETE FROM analytics_sessions WHERE started_at < NOW() - INTERVAL 365 DAY;
  DELETE FROM analytics_login_attempts WHERE created_at < NOW() - INTERLIMIT 90 DAY;
  DELETE FROM analytics_audit_log WHERE created_at < NOW() - INTERVAL 365 DAY;
  DELETE FROM analytics_rate_limits WHERE expires_at < NOW();
END;
