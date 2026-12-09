CREATE TABLE IF NOT EXISTS analytics_sites (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  public_key CHAR(32) NOT NULL UNIQUE,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS analytics_visitors (
  id CHAR(36) PRIMARY KEY,
  site_id BIGINT UNSIGNED NOT NULL,
  first_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_site_last_seen (site_id,last_seen_at),
  FOREIGN KEY (site_id) REFERENCES analytics_sites(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS analytics_sessions (
  id CHAR(36) PRIMARY KEY,
  site_id BIGINT UNSIGNED NOT NULL,
  visitor_id CHAR(36) NOT NULL,
  started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at DATETIME NULL,
  source VARCHAR(100) NOT NULL DEFAULT 'direct',
  referrer VARCHAR(2048) NULL,
  search_keyword VARCHAR(255) NULL,
  campaign VARCHAR(255) NULL,
  gclid VARCHAR(255) NULL,
  gbraid VARCHAR(255) NULL,
  wbraid VARCHAR(255) NULL,
  country CHAR(2) NULL,
  region VARCHAR(100) NULL,
  city VARCHAR(100) NULL,
  latitude DECIMAL(8,5) NULL,
  longitude DECIMAL(8,5) NULL,
  ip_hash CHAR(64) NULL,
  device_class VARCHAR(30) NULL,
  risk_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
  risk_class ENUM('low','medium','high') NOT NULL DEFAULT 'low',
  INDEX idx_site_started (site_id,started_at),
  INDEX idx_ads (gclid,gbraid,wbraid),
  FOREIGN KEY (site_id) REFERENCES analytics_sites(id) ON DELETE CASCADE,
  FOREIGN KEY (visitor_id) REFERENCES analytics_visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS analytics_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id BIGINT UNSIGNED NOT NULL,
  session_id CHAR(36) NOT NULL,
  type VARCHAR(50) NOT NULL,
  path VARCHAR(2048) NOT NULL,
  title VARCHAR(255) NULL,
  payload JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_session_created (session_id,created_at),
  INDEX idx_site_created (site_id,created_at),
  FOREIGN KEY (site_id) REFERENCES analytics_sites(id) ON DELETE CASCADE,
  FOREIGN KEY (session_id) REFERENCES analytics_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS analytics_risk_signals (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id CHAR(36) NOT NULL,
  signal VARCHAR(100) NOT NULL,
  points TINYINT UNSIGNED NOT NULL,
  evidence JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_session (session_id),
  FOREIGN KEY (session_id) REFERENCES analytics_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS analytics_ads_conversions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id CHAR(36) NOT NULL,
  conversion_name VARCHAR(150) NOT NULL,
  conversion_value DECIMAL(12,2) NULL,
  currency CHAR(3) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (session_id) REFERENCES analytics_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
