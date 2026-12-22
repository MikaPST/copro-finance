CREATE TABLE IF NOT EXISTS document_models (
    `key` VARCHAR(64) PRIMARY KEY CHECK (CHAR_LENGTH(`key`)=64 AND `key` NOT REGEXP '[^a-f0-9]'),
    scope VARCHAR(16) NOT NULL CHECK (scope IN ('type','supplier','account')),
    type VARCHAR(16) NOT NULL CHECK (type IN ('document','expense','statement','meeting','contract','budget','quote')),
    category TEXT NOT NULL, account VARCHAR(8) NOT NULL, enabled TINYINT NOT NULL CHECK (enabled IN (0,1)),
    rev BIGINT NOT NULL CHECK (rev>0), year VARCHAR(9) NOT NULL, changed VARCHAR(32) NOT NULL,
    CHECK (
        (scope='type' AND category='' AND account='') OR
        (scope='supplier' AND type='expense' AND category<>'' AND account='') OR
        (scope='account' AND type='statement' AND category<>'' AND CHAR_LENGTH(account)=8
            AND account NOT REGEXP '[^0-9]' AND account NOT LIKE '671%')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
