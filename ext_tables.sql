#
# One row per connected website (site identifier of the site configuration).
#
CREATE TABLE tx_utkiek_connection (
	uid int(11) unsigned NOT NULL auto_increment,
	site_identifier varchar(190) DEFAULT '' NOT NULL,
	site_key varchar(190) DEFAULT '' NOT NULL,
	site_url varchar(255) DEFAULT '' NOT NULL,
	status_data mediumtext,
	status_fetched_at int(11) unsigned DEFAULT '0' NOT NULL,
	status_checked_at int(11) unsigned DEFAULT '0' NOT NULL,
	status_error varchar(40) DEFAULT '' NOT NULL,
	status_version varchar(40) DEFAULT '' NOT NULL,
	verification text,
	findings mediumtext,
	badge_svg mediumtext,
	badge_token varchar(64) DEFAULT '' NOT NULL,
	badge_fetched_at int(11) unsigned DEFAULT '0' NOT NULL,
	autoscan_enabled smallint(5) unsigned DEFAULT '1' NOT NULL,
	autoscan_fingerprint varchar(64) DEFAULT '' NOT NULL,
	autoscan_pending smallint(5) unsigned DEFAULT '0' NOT NULL,
	autoscan_last_time int(11) unsigned DEFAULT '0' NOT NULL,
	autoscan_last_result varchar(40) DEFAULT '' NOT NULL,
	crdate int(11) unsigned DEFAULT '0' NOT NULL,
	tstamp int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY site (site_identifier)
);
