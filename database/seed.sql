-- FoodHub Idempotent Sample Seed Data
SET NAMES utf8mb4;

INSERT INTO `categories` (`name`, `slug`, `description`, `sort_order`) VALUES
('Pizza', 'pizza', 'Artisanal hand-tossed pizzas baked fresh.', 1),
('Burgers', 'burgers', 'Flame-grilled burgers on toasted brioche buns.', 2),
('Sushi', 'sushi', 'Freshly prepared rolls and nigiri.', 3),
('Desserts', 'desserts', 'House-baked sweets and treats.', 4)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`),
  `sort_order` = VALUES(`sort_order`);

INSERT INTO `menu_items` (`category_id`, `name`, `slug`, `description`, `price`, `is_available`) VALUES
((SELECT `id` FROM `categories` WHERE `slug` = 'pizza'), 'Margherita Pizza', 'margherita-pizza', 'Classic mozzarella, crushed tomatoes, and fresh basil on our signature crust.', 12.99, 1),
((SELECT `id` FROM `categories` WHERE `slug` = 'pizza'), 'Pepperoni Pizza', 'pepperoni-pizza', 'Crispy pepperoni slices over melted mozzarella and slow-simmered marinara.', 14.99, 1),
((SELECT `id` FROM `categories` WHERE `slug` = 'burgers'), 'Cheeseburger', 'cheeseburger', 'Juicy beef patty with melted aged cheddar, crisp lettuce, and house sauce.', 8.99, 1),
((SELECT `id` FROM `categories` WHERE `slug` = 'sushi'), 'California Roll', 'california-roll', 'Crab, ripe avocado, and crisp cucumber rolled in seasoned sushi rice.', 7.99, 1),
((SELECT `id` FROM `categories` WHERE `slug` = 'sushi'), 'Salmon Nigiri', 'salmon-nigiri', 'Fresh Atlantic salmon slices served over hand-pressed vinegared rice.', 11.49, 1),
((SELECT `id` FROM `categories` WHERE `slug` = 'desserts'), 'Chocolate Lava Cake', 'chocolate-lava-cake', 'Warm dark chocolate cake with a rich molten fudge center.', 6.49, 1)
ON DUPLICATE KEY UPDATE
  `category_id` = VALUES(`category_id`),
  `name` = VALUES(`name`),
  `description` = VALUES(`description`),
  `price` = VALUES(`price`),
  `is_available` = VALUES(`is_available`);
