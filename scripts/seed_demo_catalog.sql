START TRANSACTION;

UPDATE settings
SET phone1 = '+201010101010'
WHERE id = 1 AND (phone1 IS NULL OR TRIM(phone1) = '');

INSERT IGNORE INTO categories (slug, name_ar, name_en, icon, sort_order)
SELECT slug, name_ar, name_en, icon, sort_order
FROM (
    SELECT 'phones' AS slug, 'هواتف' AS name_ar, 'Phones' AS name_en, 'fa-solid fa-mobile-screen-button' AS icon, 0 AS sort_order
    UNION ALL SELECT 'tablets', 'جهاز لوحي', 'Tablets', 'fa-solid fa-tablet-screen-button', 1
    UNION ALL SELECT 'laptops', 'لابتوب', 'Laptops', 'fa-solid fa-laptop', 2
    UNION ALL SELECT 'smartwatches', 'ساعات ذكية', 'Smart Watches', 'fa-solid fa-clock', 3
    UNION ALL SELECT 'flash-drives', 'فلاشات', 'Flash Drives', 'fa-solid fa-hard-drive', 4
    UNION ALL SELECT 'cameras', 'كاميرات', 'Cameras', 'fa-solid fa-camera', 5
    UNION ALL SELECT 'routers', 'راوترات', 'Routers', 'fa-solid fa-wifi', 6
    UNION ALL SELECT 'accessories', 'اكسسوارات', 'Accessories', 'fa-solid fa-headphones', 7
    UNION ALL SELECT 'used', 'مستعمل', 'Used', 'fa-solid fa-rotate', 8
) AS default_categories;

CREATE TEMPORARY TABLE demo_catalog_products LIKE products;

INSERT INTO demo_catalog_products (id, title, description, price, category_class, image_url, quantity, rating) VALUES
    (2, 'هاتف ايفون 17 الجديد', NULL, 84000.00, 'هواتف', 'images/products/product-1.png', 10, 0.0),
    (3, 'ساعة سامسونج جالكسي الترا', NULL, 3460.00, 'ساعات ذكية', 'images/products/product-13.png', 10, 0.0),
    (4, 'موبايل ايفون 15 بلس سعة (128 جيجابايت)', NULL, 44000.00, 'هواتف', 'images/products/product-3.png', 10, 0.0),
    (5, 'لابتوب من ديل، بمعالج انتل (مجدد)', NULL, 16900.00, 'لابتوب', 'images/products/product-4.png', 10, 0.0),
    (6, 'لابتوب من ديل، بمعالج انتل، شاشة 15.6 إنش', NULL, 22500.00, 'لابتوب', 'images/products/product-5.png', 10, 0.0),
    (7, 'موبايل شاومي ريدمي نوت 14 ذاكرة 8+256 جيجابايت', NULL, 13800.00, 'هواتف', 'images/products/product-6.png', 10, 0.0),
    (8, 'موبايل شاومي ريدمي نوت 14 ذاكرة 8+256 جيجابايت 5G', NULL, 9780.00, 'هواتف', 'images/products/product-30.png', 10, 0.0),
    (9, 'فلاش ميموري كلاسيك 2.0 بسعة 64 جيجابايت', NULL, 290.00, 'فلاشات', 'images/products/product-7.png', 10, 0.0),
    (11, 'ساعة سامسونج جالكسي فيت 3 الذكية', NULL, 2850.00, 'ساعات ذكية', 'images/products/product-9.png', 10, 0.0),
    (12, 'تابلت سامسونج جالكسي تاب S10 FE', NULL, 24900.00, 'جهاز لوحي', 'images/products/product-10.png', 10, 0.0),
    (13, 'سانديسك ذاكرة فلاش الترا دوال درايف', NULL, 580.00, 'فلاشات', 'images/products/product-11.png', 10, 0.0),
    (14, 'تابلت شاومي ريدمي باد اس اي 8.7', NULL, 8500.00, 'جهاز لوحي', 'images/products/product-12.png', 10, 0.0),
    (15, 'موبايل سامسونج جالاكسي A56', NULL, 19800.00, 'هواتف', 'images/products/product-2.png', 10, 0.0),
    (16, 'ساعة هواوي الذكية شاشة AMOLED', NULL, 6400.00, 'ساعات ذكية', 'images/products/product-14.png', 10, 0.0),
    (17, 'فلاش اكسوديا USB 3.20 سعة 64 جيجابايت', NULL, 320.00, 'فلاشات', 'images/products/product-15.png', 10, 0.0),
    (18, 'موسع نطاق واي فاي شبكي RE315', NULL, 1590.00, 'راوترات', 'images/products/product-75.png', 10, 0.0),
    (19, 'راوتر تي بي لينك ارشر سي 54 AC1200', NULL, 1200.00, 'راوترات', 'images/products/product-76.png', 10, 0.0),
    (20, 'محول واي فاي USB ارتشر T4U بلس', NULL, 1300.00, 'راوترات', 'images/products/product-77.png', 10, 0.0),
    (21, 'راوتر تي بي لينك TL-WA3001 ثنائي النطاق', NULL, 3733.77, 'راوترات', 'images/products/product-78.png', 10, 0.0),
    (22, 'آيفون 13 برو ماكس (مستعمل - حالة كسر زيرو)', NULL, 32000.00, 'مستعمل', 'images/products/product-79.png', 10, 0.0),
    (23, 'لابتوب ماك بوك برو M1 (مستعمل)', NULL, 45000.00, 'مستعمل', 'images/products/product-80.png', 10, 0.0),
    (24, 'سامسونج جالكسي S22 الترا (مستعمل)', NULL, 24500.00, 'مستعمل', 'images/products/product-81.png', 10, 0.0),
    (25, 'آيباد إير الجيل الرابع (مستعمل)', NULL, 18900.00, 'مستعمل', 'images/products/product-82.png', 10, 0.0),
    (26, 'ديل لاتيتيود 5420 معالج i5 (مستعمل)', NULL, 15800.00, 'مستعمل', 'images/products/product-83.png', 10, 0.0),
    (27, 'إتش بي إيليت بوك 840 G5 (مستعمل)', NULL, 12500.00, 'مستعمل', 'images/products/product-84.png', 10, 0.0),
    (28, 'بلايستيشن 4 برو 1 تيرا مع دراعين (مستعمل)', NULL, 14000.00, 'مستعمل', 'images/products/product-85.png', 10, 0.0),
    (29, 'كاميرا كانون EOS 80D مع عدسة (مستعملة)', NULL, 28000.00, 'مستعمل', 'images/products/product-86.png', 10, 0.0),
    (30, 'ساعة آبل الإصدار السادس 44 ملم (مستعملة)', NULL, 9500.00, 'مستعمل', 'images/products/product-87.png', 10, 0.0),
    (31, 'لينوفو ثينك باد X1 كربون (مستعمل)', NULL, 19800.00, 'مستعمل', 'images/products/product-88.png', 10, 0.0),
    (32, 'نينتندو سويتش النسخة المطورة (مستعمل)', NULL, 11000.00, 'مستعمل', 'images/products/product-89.png', 10, 0.0),
    (33, 'فيت USB 3.1-32 جيجابايت من سانديسك', NULL, 240.00, 'فلاشات', 'images/products/product-16.png', 10, 0.0),
    (34, 'تابلت سامسونج تاب A9 بلس', NULL, 13900.00, 'جهاز لوحي', 'images/products/product-17.png', 10, 0.0),
    (35, 'باد X9a 8GB ذاكرة رام 128 السعة', NULL, 11800.00, 'جهاز لوحي', 'images/products/product-18.png', 10, 0.0),
    (36, 'لابتوب من ديل، بمعالج انتل 16 جيجابايت', NULL, 31500.00, 'لابتوب', 'images/products/product-19.png', 10, 0.0),
    (37, 'لابتوب من لينوفو، بمعالج AMD', NULL, 15700.00, 'لابتوب', 'images/products/product-20.png', 10, 0.0),
    (38, 'كاميرا كانون EOS R50 مع عدسة 18-45 مم', NULL, 38500.00, 'كاميرات', 'images/products/product-21.png', 10, 0.0),
    (39, 'كاميرا سوني Alpha a7 IV بدون مرآة', NULL, 98000.00, 'كاميرات', 'images/products/product-22.png', 10, 0.0),
    (40, 'كاميرا نيكون D850 احترافية - دقة 45.7', NULL, 115000.00, 'كاميرات', 'images/products/product-23.png', 10, 0.0),
    (41, 'كاميرا جو برو هيرو 12 بلاك', NULL, 22000.00, 'كاميرات', 'images/products/product-24.png', 10, 0.0),
    (42, 'موبايل ذكي انفينيكس هوت 60i', NULL, 5605.49, 'هواتف', 'images/products/product-25.png', 10, 0.0),
    (43, 'موبايل ذكي نوفا 13 بذاكرة رام 12', NULL, 25999.00, 'هواتف', 'images/products/product-26.png', 10, 0.0),
    (44, 'موبايل جوجل بيكسل 9 برو ذكي', NULL, 55990.00, 'هواتف', 'images/products/product-27.png', 10, 0.0),
    (45, 'موبايل نوثينج (3a) جيل خامس', NULL, 24999.00, 'هواتف', 'images/products/product-28.png', 10, 0.0),
    (46, 'موبايل اوبو رينو شبكة الجيل الخامس', NULL, 15600.00, 'هواتف', 'images/products/product-29.png', 10, 0.0),
    (47, 'ابل تابلت ايباد برو ام 4 مقاس 13', NULL, 61890.00, 'جهاز لوحي', 'images/products/product-31.png', 10, 0.0),
    (48, 'تابلت ميت باد 11.5 سعة تخزين 256', NULL, 22950.00, 'جهاز لوحي', 'images/products/product-32.png', 10, 0.0),
    (49, 'تابلت هواوي ميت باد 12X 2025', NULL, 33289.99, 'جهاز لوحي', 'images/products/product-33.png', 10, 0.0),
    (50, 'آبل - آيباد برو 12.9 بوصة', NULL, 52000.00, 'جهاز لوحي', 'images/products/product-34.png', 10, 0.0),
    (51, 'لينوفو تاب ون MDT G85 رام 4 جيجا', NULL, 4569.00, 'جهاز لوحي', 'images/products/product-35.png', 10, 0.0),
    (52, 'جهاز ماك بوك اير 2025 (15 بوصة)', NULL, 61494.00, 'لابتوب', 'images/products/product-36.png', 10, 0.0),
    (53, 'لابتوب من لينوفو، بمعالج انتل كور', NULL, 60999.00, 'لابتوب', 'images/products/product-37.png', 10, 0.0),
    (54, 'ايسر لابتوب اسباير 5 رفيع', NULL, 53850.00, 'لابتوب', 'images/products/product-38.png', 10, 0.0),
    (55, 'لاب توب برستيج 13 ايه اي ايفو', NULL, 50699.00, 'لابتوب', 'images/products/product-39.png', 10, 0.0),
    (56, 'لينوفو لابتوب ثينك باد E14 الجيل الخامس', NULL, 68042.00, 'لابتوب', 'images/products/product-40.png', 10, 0.0),
    (57, 'لاب توب ثينك بوك 14 G2 ITL', NULL, 66000.00, 'لابتوب', 'images/products/product-41.png', 10, 0.0),
    (58, 'ساعة ذكية هواوي جي تي 6 برو 46 ملم', NULL, 13500.00, 'ساعات ذكية', 'images/products/product-42.png', 10, 0.0),
    (59, 'ساعة هواوي GT 6 ذكية 46 ملم', NULL, 8777.77, 'ساعات ذكية', 'images/products/product-43.png', 10, 0.0),
    (60, 'ساعة ريدمي 5 لايت بلاك تتميز بشاشة اموليد', NULL, 2156.73, 'ساعات ذكية', 'images/products/product-44.png', 10, 0.0),
    (61, 'ساعة ذكية X10 الترا 3 بشاشة منحنية', NULL, 720.00, 'ساعات ذكية', 'images/products/product-45.png', 10, 0.0),
    (62, 'ساعة ذكية WS10 من ويسمي', NULL, 4500.00, 'ساعات ذكية', 'images/products/product-46.png', 10, 0.0),
    (63, 'ميرف - سلسلة X10 10 - رياضية', NULL, 699.00, 'ساعات ذكية', 'images/products/product-47.png', 10, 0.0),
    (64, 'فلاشة داتا ترافيلر بسعة 128 جيجابايت', NULL, 999.00, 'فلاشات', 'images/products/product-48.png', 10, 0.0),
    (65, 'ذاكرة فلاش الترا فلير من سانديسك', NULL, 450.00, 'فلاشات', 'images/products/product-49.png', 10, 0.0),
    (66, 'سانديسك ذاكرة فلاش الترا لوكس USB', NULL, 390.00, 'فلاشات', 'images/products/product-50.png', 10, 0.0),
    (67, 'بطاقة ذاكرة ميكرو اس دي كانفاس', NULL, 429.00, 'فلاشات', 'images/products/product-51.png', 10, 0.0),
    (68, 'ليكسار ذاكرة فلاش يو اس بي 64 جيجابايت', NULL, 1299.00, 'فلاشات', 'images/products/product-52.png', 10, 0.0),
    (69, 'هيكل كاميرا اي او اس R6 مارك', NULL, 109444.00, 'كاميرات', 'images/products/product-53.png', 10, 0.0),
    (70, 'فيلتروكس عدسة 40 ملم F2.5 f/2.5 AF', NULL, 8925.00, 'كاميرات', 'images/products/product-54.png', 10, 0.0),
    (71, 'نيكون هيكل كاميرا Z 6II FX-Format', NULL, 107000.00, 'كاميرات', 'images/products/product-55.png', 10, 0.0),
    (72, 'كاميرا X-T5 فضية مع عدسة XF16', NULL, 104999.00, 'كاميرات', 'images/products/product-56.png', 10, 0.0),
    (73, 'كاميرا رقمية بدقة FHD 1080', NULL, 2940.00, 'كاميرات', 'images/products/product-57.png', 10, 0.0),
    (74, 'كاميرا رقمية بالنظام الكهروبصري', NULL, 39199.00, 'كاميرات', 'images/products/product-58.png', 10, 0.0),
    (75, 'حامل موبايل اكريليك شفاف للمكتب', NULL, 899.10, 'اكسسوارات', 'images/products/product-59.png', 10, 0.0),
    (76, 'حامل لاب توب من اوجيب قابل للطي', NULL, 196.13, 'اكسسوارات', 'images/products/product-60.png', 10, 0.0),
    (77, 'حامل شاشة LCD فردي قابل للتعديل', NULL, 1798.98, 'اكسسوارات', 'images/products/product-61.png', 10, 0.0),
    (78, 'جراب موبايل متوافق مع سامسونج', NULL, 440.55, 'اكسسوارات', 'images/products/product-62.png', 10, 0.0),
    (79, 'سلسلة موبايل ماجيك حبل قابل للإزالة', NULL, 90.00, 'اكسسوارات', 'images/products/product-63.png', 10, 0.0),
    (80, 'شاشة حماية زجاجية كاملة 5 دي', NULL, 55.00, 'اكسسوارات', 'images/products/product-64.png', 10, 0.0),
    (81, 'شاشة حماية لهواوي ميت باد 12X', NULL, 200.00, 'اكسسوارات', 'images/products/product-65.png', 10, 0.0),
    (82, 'ماوس بلوتوث لاسلكي W10', NULL, 160.00, 'اكسسوارات', 'images/products/product-66.png', 10, 0.0),
    (83, 'لوحة مفاتيح ألعاب ميكانيكية (K6)', NULL, 317.00, 'اكسسوارات', 'images/products/product-67.png', 10, 0.0),
    (84, 'ذراع تحكم اكس بوكس 360', NULL, 380.00, 'اكسسوارات', 'images/products/product-68.png', 10, 0.0),
    (85, 'مودم راوتر تي بي لينك AC1200', NULL, 2945.00, 'راوترات', 'images/products/product-69.png', 10, 0.0),
    (86, 'راوتر جيجابت واي فاي 6 نطاق مزدوج', NULL, 1800.00, 'راوترات', 'images/products/product-70.png', 10, 0.0),
    (87, 'راوتر MT110 أسود يدعم اتصال USB', NULL, 3108.00, 'راوترات', 'images/products/product-71.png', 10, 0.0),
    (88, 'دي اس ال X1852E لينك 6 AX1800', NULL, 3333.00, 'راوترات', 'images/products/product-72.png', 10, 0.0),
    (89, 'لينكسيس راوتر مودم واي فاي ذكي', NULL, 24999.00, 'راوترات', 'images/products/product-73.png', 10, 0.0);

INSERT IGNORE INTO products (id, title, description, price, category_class, image_url, quantity, rating)
SELECT id, title, description, price, category_class, image_url, quantity, rating FROM demo_catalog_products;

INSERT IGNORE INTO branch_product_stock (branch_id, product_id, stock)
SELECT b.id, p.id, p.quantity
FROM branches b
CROSS JOIN products p
JOIN demo_catalog_products demo ON demo.id = p.id AND demo.title = p.title AND demo.image_url = p.image_url
WHERE b.is_default = 1 AND b.is_active = 1;

DROP TEMPORARY TABLE demo_catalog_products;

COMMIT;
