-- foods_seed.sql : more categories + about 50 more foods
-- Run it ONE time only (running it again re-creates the same list of foods without photos).
SET NAMES utf8mb4;

INSERT INTO categories (id, title, image_name, active) VALUES
 (4,  'Biryani & Rice',        NULL, 'Yes'),
 (5,  'Fried Chicken & Kebab', NULL, 'Yes'),
 (6,  'Noodles & Pasta',       NULL, 'Yes'),
 (7,  'Snacks & Sides',        NULL, 'Yes'),
 (8,  'Bangladeshi Specials',  NULL, 'Yes'),
 (9,  'Desserts',              NULL, 'Yes'),
 (10, 'Beverages',             NULL, 'Yes'),
 (11, 'Chef Specials',         NULL, 'Yes')
ON DUPLICATE KEY UPDATE title = VALUES(title), active = 'Yes';

UPDATE categories SET active = 'Yes' WHERE id IN (1, 2, 3);

-- the old "Special Meal" foods go to Chef Specials
UPDATE foods SET category_id = 11 WHERE category_id IS NULL;

-- remove foods from an earlier run of this file (they have no photo)
DELETE FROM foods WHERE image_name IS NULL;

INSERT INTO foods (title, description, price, image_name, category_id) VALUES
 -- Burger (1)
 ('Double Beef Burger',       'Two juicy beef patties, cheese, lettuce and house sauce',       320.00, NULL, 1),
 ('Mushroom Swiss Burger',    'Beef patty topped with sauteed mushrooms and melted cheese',    290.00, NULL, 1),
 -- Pizza (2)
 ('Margherita Pizza',         'Classic tomato sauce, mozzarella and fresh basil',              380.00, NULL, 2),
 ('Pepperoni Pizza',          'Loaded with spicy pepperoni and extra cheese',                  520.00, NULL, 2),
 ('BBQ Chicken Pizza',        'Smoky BBQ sauce, grilled chicken and onions',                   560.00, NULL, 2),
 ('Veggie Supreme Pizza',     'Capsicum, mushroom, olives, corn and mozzarella',               450.00, NULL, 2),
 ('Beef Sausage Pizza',       'Beef sausage slices with cheese and herbs',                     540.00, NULL, 2),
 -- Sandwich (3)
 ('Chicken Tikka Sandwich',   'Spicy tikka chicken with mint mayo in toasted bread',           200.00, NULL, 3),
 ('Egg Mayo Sandwich',        'Soft egg mayo filling with fresh cucumber',                     140.00, NULL, 3),
 ('Beef Steak Sandwich',      'Tender beef strips with caramelised onion and cheese',          260.00, NULL, 3),
 -- Biryani & Rice (4)
 ('Kacchi Biryani',           'Traditional mutton kacchi with aromatic rice and potato',       380.00, NULL, 4),
 ('Chicken Biryani',          'Fragrant basmati rice with tender chicken pieces',              280.00, NULL, 4),
 ('Beef Tehari',              'Old Dhaka style tehari cooked with mustard oil',                250.00, NULL, 4),
 ('Morog Polao',              'Polao rice served with spicy chicken roast',                    320.00, NULL, 4),
 ('Mutton Biryani',           'Slow cooked mutton biryani with boiled egg',                    450.00, NULL, 4),
 ('Egg Fried Rice',           'Wok fried rice with egg, carrot and spring onion',              220.00, NULL, 4),
 -- Fried Chicken & Kebab (5)
 ('Crispy Fried Chicken',     'Two pieces of golden crispy fried chicken',                     240.00, NULL, 5),
 ('Chicken Wings',            'Six hot and spicy chicken wings',                               260.00, NULL, 5),
 ('Chicken Tikka',            'Charcoal grilled chicken marinated in yoghurt and spices',      300.00, NULL, 5),
 ('Seekh Kebab',              'Minced beef kebabs with mint chutney',                          280.00, NULL, 5),
 ('Chicken Nuggets',          'Eight crunchy chicken nuggets with dip',                        190.00, NULL, 5),
 ('Chicken Shashlik',         'Skewered chicken and vegetables with smoky sauce',              340.00, NULL, 5),
 -- Noodles & Pasta (6)
 ('Chicken Chowmein',         'Stir fried noodles with chicken and vegetables',                200.00, NULL, 6),
 ('Beef Chowmein',            'Noodles tossed with beef strips and vegetables',                240.00, NULL, 6),
 ('Spaghetti Bolognese',      'Spaghetti in rich minced beef tomato sauce',                    320.00, NULL, 6),
 ('Creamy Alfredo Pasta',     'Penne in creamy white sauce with chicken',                      340.00, NULL, 6),
 ('Mac and Cheese',           'Baked macaroni with a golden cheesy top',                       280.00, NULL, 6),
 ('Thai Noodle Soup',         'Hot and tangy noodle soup with chicken and herbs',              230.00, NULL, 6),
 -- Snacks & Sides (7)
 ('French Fries',             'Crispy golden fries with ketchup',                              120.00, NULL, 7),
 ('Cheesy Fries',             'Fries topped with hot melted cheese sauce',                     160.00, NULL, 7),
 ('Chicken Momo',             'Eight steamed dumplings with spicy dip',                        180.00, NULL, 7),
 ('Samosa',                   'Four crispy samosas filled with spiced potato and peas',         80.00, NULL, 7),
 ('Onion Rings',              'Beer battered style crunchy onion rings',                       130.00, NULL, 7),
 ('Chicken Roll',             'Paratha roll with chicken, onion and chutney',                  150.00, NULL, 7),
 -- Bangladeshi Specials (8)
 ('Beef Bhuna with Paratha',  'Slow cooked beef bhuna with two hot parathas',                  280.00, NULL, 8),
 ('Hilsa Fish Curry with Rice','Fresh ilish in mustard gravy with steamed rice',               450.00, NULL, 8),
 ('Bhuna Khichuri with Egg',  'Spiced khichuri served with beguni and fried egg',              240.00, NULL, 8),
 ('Chicken Roast with Polao', 'Sweet and spicy chicken roast with polao',                      330.00, NULL, 8),
 ('Beef Rezala',              'Mild creamy beef rezala with naan',                             300.00, NULL, 8),
 ('Dal Bhat Combo',           'Rice, dal, vegetable bhaji, fried egg and salad',               180.00, NULL, 8),
 -- Desserts (9)
 ('Rasmalai',                 'Two soft cottage cheese discs in sweet saffron milk',           120.00, NULL, 9),
 ('Firni',                    'Traditional rice pudding topped with pistachio',                 90.00, NULL, 9),
 ('Chocolate Lava Cake',      'Warm cake with a melting chocolate centre',                     180.00, NULL, 9),
 ('Brownie with Ice Cream',   'Fudgy brownie served with vanilla ice cream',                   200.00, NULL, 9),
 ('Gulab Jamun',              'Three syrup soaked milk dumplings',                             100.00, NULL, 9),
 ('Cheesecake Slice',         'Creamy baked cheesecake with berry sauce',                      220.00, NULL, 9),
 -- Beverages (10)
 ('Mango Lassi',              'Thick yoghurt drink blended with ripe mango',                   120.00, NULL, 10),
 ('Cold Coffee',              'Chilled coffee with milk and ice cream',                        150.00, NULL, 10),
 ('Fresh Orange Juice',       'Freshly squeezed orange juice, no sugar added',                 130.00, NULL, 10),
 ('Chocolate Milkshake',      'Rich chocolate shake topped with whipped cream',                190.00, NULL, 10),
 ('Masala Tea',               'Hot milk tea with ginger and cardamom',                          40.00, NULL, 10),
 ('Lemon Mint Cooler',        'Refreshing lemon, mint and soda',                                90.00, NULL, 10);