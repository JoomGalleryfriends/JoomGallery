ALTER TABLE `#__joomgallery_configs` ADD `jg_detail_view_show_position` TINYINT(1) NOT NULL DEFAULT 1 AFTER `jg_detail_view_show_image_size`;
ALTER TABLE `#__joomgallery_configs` ADD `jg_detail_view_navigation_thumbs` TINYINT(1) NOT NULL DEFAULT 0 AFTER `jg_detail_view_show_position`;
ALTER TABLE `#__joomgallery_configs` ADD `jg_detail_view_navigation_thumbsize` INT NOT NULL DEFAULT 100 AFTER `jg_detail_view_navigation_thumbs`;
ALTER TABLE `#__joomgallery_configs` ADD `jg_detail_view_navigation_first_last` TINYINT(1) NOT NULL DEFAULT 0 AFTER `jg_detail_view_navigation_thumbsize`;
