-- First-party, privacy-conscious traffic events for the ANERP public preview.
-- Identifiers are HMAC-hashed by the API; IP addresses and raw user-agent strings are never stored.
CREATE TABLE IF NOT EXISTS website_traffic_events (
  id BIGSERIAL PRIMARY KEY,
  visitor_hash VARCHAR(64) NOT NULL,
  session_hash VARCHAR(64) NOT NULL,
  event_type VARCHAR(24) NOT NULL CHECK (event_type IN ('page_view', 'heartbeat', 'cta_click')),
  page_path VARCHAR(255) NOT NULL,
  referrer_host VARCHAR(255),
  event_name VARCHAR(80),
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS website_traffic_events_created_idx
  ON website_traffic_events (created_at DESC);
CREATE INDEX IF NOT EXISTS website_traffic_events_type_created_idx
  ON website_traffic_events (event_type, created_at DESC);
CREATE INDEX IF NOT EXISTS website_traffic_events_visitor_created_idx
  ON website_traffic_events (visitor_hash, created_at DESC);
CREATE INDEX IF NOT EXISTS website_traffic_events_path_created_idx
  ON website_traffic_events (page_path, created_at DESC);
