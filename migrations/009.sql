CREATE TABLE IF NOT EXISTS document_models (
 key TEXT PRIMARY KEY NOT NULL CHECK(length(key)=64 AND key NOT GLOB '*[^a-f0-9]*'),
 scope TEXT NOT NULL CHECK(scope IN ('type','supplier','account')),
 type TEXT NOT NULL CHECK(type IN ('document','expense','statement','meeting','contract','budget','quote')),
 category TEXT NOT NULL,
 account TEXT NOT NULL,
 enabled INTEGER NOT NULL CHECK(enabled IN (0,1)),
 rev INTEGER NOT NULL CHECK(rev>0),
 year TEXT NOT NULL,
 changed TEXT NOT NULL,
 CHECK (
   (scope='type' AND category='' AND account='') OR
   (scope='supplier' AND type='expense' AND category<>'' AND account='') OR
   (scope='account' AND type='statement' AND category<>'' AND length(account)=8
     AND account NOT GLOB '*[^0-9]*' AND account NOT LIKE '671%')
 )
);
