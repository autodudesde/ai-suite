CREATE TABLE tx_aisuite_domain_model_server_prompt_template (
    name varchar(255) DEFAULT '',
    prompt text,
    scope varchar(255) DEFAULT '',
    type varchar(255) DEFAULT '',
);

CREATE TABLE tx_aisuite_domain_model_custom_prompt_template (
    name varchar(255) DEFAULT '',
    prompt text,
    scope varchar(255) DEFAULT '',
    type varchar(255) DEFAULT '',
);

CREATE TABLE tx_aisuite_domain_model_global_instructions (
    name varchar(255) DEFAULT '',
    instructions text,
    scope varchar(255) DEFAULT '',
    use_for_subtree tinyint(3) DEFAULT '0' NOT NULL,
    extend_previous_instructions tinyint(3) DEFAULT '0' NOT NULL,
    override_predefined_prompt tinyint(3) DEFAULT '0' NOT NULL,
    context VARCHAR(255) DEFAULT '' NOT NULL,
    selected_pages VARCHAR(255) DEFAULT '',
    selected_directories LONGTEXT DEFAULT NULL,
    apply_to_files tinyint(3) DEFAULT '1' NOT NULL
);

CREATE TABLE tx_aisuite_domain_model_requests (
    free_requests int(10) DEFAULT '0',
    paid_requests int(10) DEFAULT '0',
    abo_requests int(10) DEFAULT '0',
    model_type varchar(255) DEFAULT '',
    api_key varchar(255) DEFAULT ''
);

CREATE TABLE tx_aisuite_domain_model_backgroundtask (
    uuid varchar(128) DEFAULT '',
    type varchar(255) DEFAULT '',
    scope varchar(255) DEFAULT '',

    colPos int(11) DEFAULT '0',
    sys_language_uid int(11) DEFAULT '0',
    parent_uuid varchar(64) DEFAULT '',
    column varchar(255) DEFAULT '',
    slug varchar(2048) DEFAULT '',
    answer text,
    status varchar(40) DEFAULT '',
    error text,
    crdate int(11) DEFAULT '0',
    expires_at int(11) DEFAULT '0' NOT NULL,

    table_name text,
    id_column text,
    table_uid int(11) DEFAULT 0,
    mode varchar(20) DEFAULT '',
    model varchar(50) DEFAULT '',
    handled_by_cli tinyint(3) DEFAULT '0' NOT NULL,
    changed_fields text,

    PRIMARY KEY (uuid, type)
);

CREATE TABLE be_groups (
    aiSuiteApiKey text,
    openAiApiKey text,
    anthropicApiKey text,
    aiModelHubApiKey text,
    mittwaldAiModelHubApiKey text,
    googleTranslateApiKey text,
    deeplApiKey text,
    deeplApiMode tinyint(3) DEFAULT '0' NOT NULL,
    midjourneyApiKey text,
    midjourneyId text,
    mediaStorageFolder text,
    tx_aisuite_onboarding_key varchar(64) DEFAULT '' NOT NULL
);

CREATE TABLE tx_aisuite_domain_model_glossar (
    input varchar(255) DEFAULT '' NOT NULL
);

CREATE TABLE tx_aisuite_domain_model_deepl (
    glossar_uuid varchar(255) DEFAULT '' NOT NULL,
    root_page_uid int(11) DEFAULT 0,
    source_lang varchar(10) DEFAULT '' NOT NULL,
    target_lang varchar(10) DEFAULT '' NOT NULL,
    default_language_id int(11) DEFAULT 0,
    target_language_id int(11) DEFAULT 0,
    external tinyint(3) DEFAULT '0' NOT NULL
);

CREATE TABLE tx_aisuite_audit_result (
    page_uid int(11) DEFAULT 0 NOT NULL,
    language_uid int(11) DEFAULT 0 NOT NULL,
    audit_type varchar(20) DEFAULT '' NOT NULL,
    keyword varchar(255) DEFAULT '' NOT NULL,
    run_ts int(11) DEFAULT 0 NOT NULL,
    result longtext,
    KEY page_type (page_uid, audit_type, language_uid)
);

CREATE TABLE tx_aisuite_domain_model_provenance (
    tablename varchar(255) DEFAULT '' NOT NULL,
    record_uid int(11) DEFAULT 0 NOT NULL,
    workspace int(11) DEFAULT 0 NOT NULL,
    mode varchar(20) DEFAULT '' NOT NULL,
    model varchar(255) DEFAULT '' NOT NULL,
    client varchar(100) DEFAULT '' NOT NULL,
    feature varchar(50) DEFAULT '' NOT NULL,
    be_user int(11) DEFAULT 0 NOT NULL,
    crdate int(11) DEFAULT 0 NOT NULL,
    source_hash text,
    source_fields text,
    reviewed_by int(11) DEFAULT 0 NOT NULL,
    reviewed_at int(11) DEFAULT 0 NOT NULL,
    edited_by int(11) DEFAULT 0 NOT NULL,
    edited_at int(11) DEFAULT 0 NOT NULL,
    KEY record (tablename, record_uid),
    KEY overview (workspace, feature, mode),
    KEY sorting (crdate)
);

CREATE TABLE tx_aisuite_domain_model_byom_model (
    title varchar(80) DEFAULT '' NOT NULL,
    icon_file int(11) unsigned DEFAULT '0' NOT NULL,
    booking int(11) unsigned DEFAULT '0' NOT NULL,
    purpose varchar(10) DEFAULT 'text' NOT NULL,
    api_model varchar(200) DEFAULT '' NOT NULL,
    api_key varchar(1024) DEFAULT '' NOT NULL,
    api_version varchar(30) DEFAULT '' NOT NULL,
);
