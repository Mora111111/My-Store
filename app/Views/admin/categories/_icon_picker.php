<?php
$icons = [
    ['tag', 'Tag', 'وسم'],
    ['tags', 'Tags', 'وسوم'],
    ['box', 'Box', 'صندوق'],
    ['boxes-stacked', 'Inventory', 'مخزون'],
    ['basket-shopping', 'Shopping basket', 'سلة تسوق'],
    ['cart-shopping', 'Shopping cart', 'عربة تسوق'],
    ['bag-shopping', 'Shopping bag', 'حقيبة تسوق'],
    ['store', 'Store', 'متجر'],
    ['gift', 'Gift', 'هدية'],
    ['shirt', 'Shirt', 'قميص', 'Shirt clothing clothes apparel قميص ملابس أزياء'],
    ['socks', 'Socks', 'جوارب'],
    ['shoe-prints', 'Shoes', 'أحذية', 'Shoes footwear أحذية حذاء'],
    ['hat-cowboy', 'Hat', 'قبعة'],
    ['glasses', 'Glasses', 'نظارات', 'Glasses eyewear نظارات'],
    ['vest', 'Vest', 'سترة'],
    ['ring', 'Ring', 'خاتم', 'Ring jewelry خاتم مجوهرات'],
    ['gem', 'Gem', 'جوهرة', 'Gem jewelry جوهرة مجوهرات'],
    ['clock', 'Watch', 'ساعة', 'Clock watch ساعة'],
    ['mobile-screen-button', 'Phone', 'هاتف', 'Phone mobile smartphone هاتف جوال موبايل'],
    ['laptop', 'Laptop', 'حاسوب محمول', 'Laptop electronics computer حاسوب محمول إلكترونيات لابتوب كمبيوتر'],
    ['desktop', 'Desktop computer', 'كمبيوتر مكتبي', 'Desktop computer كمبيوتر مكتبي حاسوب'],
    ['tablet-screen-button', 'Tablet', 'جهاز لوحي', 'Tablet جهاز لوحي تابلت'],
    ['headphones', 'Headphones', 'سماعات', 'Headphones audio سماعات صوت'],
    ['camera', 'Camera', 'كاميرا', 'Camera photography كاميرا تصوير'],
    ['tv', 'TV', 'تلفزيون', 'TV television تلفزيون شاشة'],
    ['keyboard', 'Keyboard', 'لوحة مفاتيح'],
    ['computer-mouse', 'Mouse', 'فأرة ماوس'],
    ['plug', 'Plug', 'قابس', 'Plug accessories electronics قابس كهرباء إلكترونيات'],
    ['battery-full', 'Battery', 'بطارية', 'Battery power بطارية'],
    ['hard-drive', 'Storage drive', 'قرص تخزين'],
    ['gamepad', 'Game controller', 'يد تحكم', 'Game gaming controller ألعاب لعبة يد تحكم'],
    ['dice', 'Dice', 'نرد', 'Dice board game نرد ألعاب لوحية'],
    ['puzzle-piece', 'Puzzle', 'أحجية', 'Puzzle toys أحجية ألعاب'],
    ['robot', 'Robot', 'روبوت', 'Robot toys روبوت ألعاب'],
    ['utensils', 'Food', 'طعام', 'Food dining طعام أكل مطاعم'],
    ['burger', 'Burger', 'برغر', 'Burger fast food برغر وجبات'],
    ['pizza-slice', 'Pizza', 'بيتزا', 'Pizza food بيتزا طعام'],
    ['bread-slice', 'Bread', 'خبز', 'Bread bakery خبز مخبوزات'],
    ['apple-whole', 'Fruit', 'فاكهة', 'Fruit apple فاكهة تفاح'],
    ['carrot', 'Vegetables', 'خضار', 'Vegetables carrot خضار جزر'],
    ['mug-hot', 'Coffee', 'قهوة', 'Coffee tea drinks قهوة شاي مشروبات'],
    ['ice-cream', 'Ice cream', 'آيس كريم', 'Ice cream dessert آيس كريم حلوى'],
    ['spray-can-sparkles', 'Perfume', 'عطور', 'Perfume fragrance beauty عطور عطر تجميل'],
    ['pump-soap', 'Skincare', 'عناية بالبشرة', 'Soap skincare beauty صابون عناية بشرة تجميل'],
    ['wand-magic-sparkles', 'Beauty', 'تجميل', 'Beauty cosmetics makeup تجميل مكياج'],
    ['heart-pulse', 'Health', 'صحة', 'Health wellness صحة عافية'],
    ['briefcase-medical', 'Medical supplies', 'مستلزمات طبية'],
    ['baby', 'Baby products', 'مستلزمات الرضع', 'Baby products أطفال رضع'],
    ['baby-carriage', 'Stroller', 'عربة أطفال'],
    ['paw', 'Pets', 'حيوانات أليفة', 'Pets حيوانات أليفة'],
    ['leaf', 'Plants', 'نباتات', 'Plants organic نباتات عضوي'],
    ['seedling', 'Gardening', 'زراعة', 'Gardening حديقة زراعة'],
    ['couch', 'Sofa', 'أريكة', 'Sofa furniture أريكة أثاث'],
    ['chair', 'Chair', 'كرسي', 'Chair furniture كرسي أثاث'],
    ['bed', 'Bed', 'سرير', 'Bed bedding سرير مفروشات'],
    ['kitchen-set', 'Kitchen', 'أدوات المطبخ', 'Kitchen appliances مطبخ أدوات منزلية'],
    ['house', 'Home decor', 'منزل ديكور'],
    ['screwdriver-wrench', 'Tools', 'أدوات صيانة', 'Tools hardware أدوات صيانة'],
    ['paint-roller', 'Paint', 'طلاء', 'Paint renovation دهان طلاء'],
    ['book', 'Books', 'كتب', 'Books كتب كتاب'],
    ['pen', 'Pens', 'أقلام', 'Pens stationery أقلام قرطاسية'],
    ['palette', 'Arts', 'فنون', 'Arts crafts فنون رسم'],
    ['dumbbell', 'Fitness', 'لياقة', 'Fitness gym لياقة أوزان رياضة'],
    ['futbol', 'Football', 'كرة قدم', 'Sports football soccer ball رياضة كرة قدم'],
];
$iconValue = $selected['icon'] ?? '';
$defaultIcon = Category::DEFAULT_ICON;
$iconName = lang($iconValue === '' ? 'category_icon_choose' : 'category_icon_current');
foreach ($icons as [$icon, $nameEn, $nameAr]) {
    if ($iconValue === 'fa-solid fa-' . $icon) {
        $iconName = $currentLang === 'ar' ? $nameAr : $nameEn;
        break;
    }
}
?>
<div class="form_row category-icon-picker" data-icon-picker>
  <label id="category-icon-label" for="category-icon-toggle"><?= lang('category_icon') ?></label>
  <input type="hidden" id="category-icon" name="icon" value="<?= $adminEscape($iconValue) ?>">
  <button type="button" id="category-icon-toggle" class="category-icon-toggle" aria-labelledby="category-icon-label category-icon-name" aria-expanded="false" aria-controls="category-icon-panel">
    <i id="category-icon-preview" class="<?= $adminEscape($iconValue ?: $defaultIcon) ?>" aria-hidden="true"></i>
    <span id="category-icon-name"><?= $adminEscape($iconName) ?></span>
    <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
  </button>
  <div id="category-icon-panel" class="category-icon-panel" hidden>
    <label for="category-icon-search"><?= lang('category_icon_search') ?></label>
    <input type="search" id="category-icon-search" dir="auto" autocomplete="off">
    <button type="button" class="btn-update category-icon-clear" data-icon="" data-preview="<?= $adminEscape($defaultIcon) ?>" data-name="<?= $adminEscape(lang('category_icon_choose')) ?>" aria-pressed="<?= $iconValue === '' ? 'true' : 'false' ?>">
      <?= lang('category_icon_clear') ?>
    </button>
    <div class="category-icon-grid">
      <?php foreach ($icons as $entry): ?>
        <?php
        [$icon, $nameEn, $nameAr] = $entry;
        $class = 'fa-solid fa-' . $icon;
        $name = $currentLang === 'ar' ? $nameAr : $nameEn;
        $keywords = implode(' ', array_slice($entry, 1));
        ?>
        <button type="button" data-icon="<?= $class ?>" data-name="<?= $adminEscape($name) ?>" data-search="<?= $adminEscape($keywords) ?>" aria-pressed="<?= $iconValue === $class ? 'true' : 'false' ?>">
          <i class="<?= $class ?>" aria-hidden="true"></i>
          <span><?= $adminEscape($name) ?></span>
        </button>
      <?php endforeach; ?>
    </div>
    <p data-icon-empty role="status" hidden><?= lang('category_icon_empty') ?></p>
  </div>
</div>
