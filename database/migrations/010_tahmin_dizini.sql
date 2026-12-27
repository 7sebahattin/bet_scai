-- Maçın son tahminini bulmayı hızlandırır.
ALTER TABLE predictions ADD KEY ix_predictions_match_session (match_id, analysis_session_id);
