ALTER TABLE tenant_ui_preferences
    ADD COLUMN regime_normal_auto_select TINYINT(1) NOT NULL DEFAULT 0
    AFTER reports_show_indicators;
