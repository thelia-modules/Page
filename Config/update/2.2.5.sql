-- Versions before 2.2.3 created a tag from an empty tag field. Its links to pages go with it (ON DELETE CASCADE).
DELETE FROM `page_tag` WHERE `tag` IS NULL OR TRIM(`tag`) = '';
