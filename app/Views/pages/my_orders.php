<style>
    .my-orders-container { padding: 120px 20px 80px; min-height: 60vh; }
    .table-responsive { width: 100%; overflow-x: auto; background: #fff; border-radius: 10px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
    .orders-table { width: 100%; border-collapse: collapse; min-width: 600px; }
    .orders-table th, .orders-table td { padding: 15px; text-align: right; border-bottom: 1px solid #eee; }
    .orders-table th { background: var(--main-color); color: white; }
    .orders-table tr:hover { background: #f9f9f9; }

    .status-badge { padding: 6px 12px; border-radius: 20px; font-size: 13px; font-weight: bold; color: white; display: inline-block; }
    .status-pending { background: #ffc107; color: #000; }
    .status-shipped { background: #17a2b8; color: #fff; }
    .status-completed { background: #28a745; color: #fff; }
    .status-cancelled { background: #dc3545; color: #fff; }

    .btn-view { background: var(--main-color); color: white; padding: 6px 12px; border-radius: 4px; border: none; cursor: pointer; transition: 0.3s; display: inline-block; text-decoration: none; }
    .btn-view:hover { background: var(--color-hover); }

    .btn-delete-order { background: #dc3545; color: white; padding: 6px 12px; border-radius: 4px; border: none; cursor: pointer; text-decoration: none; display: inline-block; margin-right: 5px; transition: 0.3s; font-size: 14px;}
    .btn-delete-order:hover { background: #c82333; }

    .btn-hide-order { background: #6c757d; color: white; padding: 6px 12px; border-radius: 4px; border: none; cursor: pointer; text-decoration: none; display: inline-block; margin-right: 5px; transition: 0.3s; font-size: 14px;}
    .btn-hide-order:hover { background: #5a6268; }

    .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.6); }
    .modal-content { background-color: #fff; margin: 10% auto; padding: 20px; border-radius: 8px; width: 90%; max-width: 600px; position: relative; }
    .close-modal { position: absolute; top: 15px; right: 20px; font-size: 28px; font-weight: bold; cursor: pointer; color: #777; }
    .close-modal:hover { color: #d9534f; }
    .product-item { display: flex; align-items: center; border-bottom: 1px solid #eee; padding: 10px 0; }
    .product-item img { width: 60px; height: 60px; object-fit: contain; margin-left: 15px; border: 1px solid #ddd; border-radius: 5px; }
</style>

<main class="main">
    <section class="my-orders-container container">
      <h2 class="main_title">سجل طلباتي</h2>

      <?php if(isset($_GET['cancel_error'])): ?>
          <div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 5px; margin-bottom: 20px; text-align: center;">
              <?php echo htmlspecialchars($_GET['cancel_error']); ?>
          </div>
      <?php endif; ?>

      <?php if(!empty($_SESSION['order_flash_error'])): ?>
          <div style="background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; font-weight: bold;">
              <?php echo htmlspecialchars($_SESSION['order_flash_error']); ?>
          </div>
      <?php endif; ?>

      <?php if(!empty($_SESSION['order_flash_success'])): ?>
          <div style="background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; font-weight: bold;">
              <?php echo htmlspecialchars($_SESSION['order_flash_success']); ?>
          </div>
      <?php endif; ?>

      <?php unset($_SESSION['order_flash_error'], $_SESSION['order_flash_success']); ?>

      <div class="table-responsive">
        <table class="orders-table">
            <thead>
                <tr>
                    <th>رقم الطلب</th>
                    <th>تاريخ الطلب</th>
                    <th>الإجمالي</th>
                    <th>حالة الطلب</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $status_map = [
                    'قيد المراجعة' => 'status-pending',
                    'تم الشحن' => 'status-shipped',
                    'مكتمل' => 'status-completed',
                    'ملغي' => 'status-cancelled'
                ];
                ?>
                <?php if (!empty($orders)): ?>
                    <?php foreach ($orders as $row):
                        $status = $row['status'] ?? 'قيد المراجعة';
                        $status_class = $status_map[$status] ?? 'status-pending';
                        $deliveryCode = Order::getVisibleDeliveryCode($row);
                        $variantLabels = array_values(array_unique(array_filter(array_map(Order::variantLabel(...), Order::productItems($row)))));
                        $date = isset($row['created_at']) ? date('Y-m-d', strtotime($row['created_at'])) : '';
                    ?>
                    <tr>
                        <td>
                            <?= Order::renderOrderBadge((int)$row['id']) ?>
                            <?php foreach ($variantLabels as $label): ?><small class="order-variant-label"><bdi><?= htmlspecialchars($label) ?></bdi></small><?php endforeach; ?>
                            <?php if ($deliveryCode !== ''): ?>
                                <div style="margin-top:6px; font-size:12px;">
                                    <?= lang('delivery_code_label') ?> <?= Order::renderDeliveryCodeBadge($deliveryCode) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $date; ?></td>
                        <td style="font-weight:bold;"><?php echo Money::formatNumber($row['total_price'] ?? 0); ?> جنيه</td>
                        <td>
                            <span class="status-badge <?php echo $status_class; ?>"><?= htmlspecialchars(lang(Order::statusKey($status)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                            <?php foreach ($orderReturns[$row['id']]['requests'] ?? [] as $request): ?>
                                <div class="order-return-status">
                                    <span class="status-badge <?= match ($request['status']) {
                                        'completed' => 'status-completed', 'rejected' => 'status-cancelled', default => 'status-pending',
                                    } ?>"><?= lang('return_tab') ?> · <?= lang('return_status_' . $request['status']) ?></span>
                                    <?php if ($request['admin_note'] !== null): ?>
                                        <small><?= htmlspecialchars($request['admin_note'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </td>
                        <td>
                            <?php if ($trackingPath = Order::trackingPath($row['tracking_token'] ?? null)): ?>
                                <a href="<?= htmlspecialchars($trackingPath) ?>" class="btn-view"><?= htmlspecialchars(lang('order_tracking_title')) ?></a>
                            <?php endif; ?>
                            <a href="/my-orders/invoice?id=<?php echo $row['id']; ?>" class="btn-view"><i class="fa-solid fa-file-invoice"></i> الفاتورة</a>                            
                            <?php if (!empty($orderReturns[$row['id']]['items'])): ?>
                                <button type="button" class="btn-view" data-return-open="return-order-<?= (int)$row['id'] ?>"><?= lang('return_request') ?></button>
                            <?php endif; ?>
                            <?php if ($status === 'قيد المراجعة'): ?>
                                <?php $isOnlineLocked = ($row['payment_method'] ?? 'cod') !== 'cod' || ($row['payment_status'] ?? 'pending') === 'paid'; ?>
                                <?php if ($isOnlineLocked): ?>
                                    <button type="button" class="btn-delete-order" style="cursor:not-allowed; opacity:0.85;" onclick="alert('<?= htmlspecialchars(lang('cancel_online_error_msg')); ?>');"><i class="fa-solid fa-lock"></i> <?= lang('cannot_cancel_label') ?></button>
                                <?php else: ?>
                                    <form action="/my-orders/cancel" method="POST" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo CSRF::generate(); ?>">
                                        <input type="hidden" name="order_id" value="<?php echo $row['id']; ?>">
                                        <button type="submit" class="btn-delete-order" onclick="return confirm('هل أنت متأكد من إلغاء هذا الطلب؟');"><i class="fa-solid fa-xmark"></i> إلغاء الطلب</button>
                                    </form>
                                <?php endif; ?>
                            <?php elseif ($status === 'ملغي' || $status === 'مكتمل'): ?>
                                <form action="/my-orders/hide" method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo CSRF::generate(); ?>">
                                    <input type="hidden" name="order_id" value="<?php echo $row['id']; ?>">
                                    <button type="submit" class="btn-hide-order" onclick="return confirm('هل أنت متأكد من مسح هذا الطلب من السجل؟');"><i class="fa-solid fa-trash-can"></i> مسح السجل</button>
                                </form>
                            <?php else: ?>
                                <span style="color: #999; font-size: 12px; margin-right: 10px;">لا يمكن الإلغاء</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan='5' style='text-align: center; padding: 30px; color:#777;'>لا يوجد لديك طلبات سابقة حتى الآن.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
      </div>
      <?php foreach ($orderReturns as $orderId => $returnData): ?>
        <?php if (empty($returnData['items'])) { continue; } ?>
        <dialog id="return-order-<?= (int)$orderId ?>" class="order-return-dialog" aria-labelledby="return-title-<?= (int)$orderId ?>">
          <form method="post" action="/my-orders/return" data-return-form data-quantity-error="<?= htmlspecialchars(lang('return_invalid_quantity'), ENT_QUOTES, 'UTF-8') ?>">
            <h3 id="return-title-<?= (int)$orderId ?>"><?= lang('return_request') ?> <?= Order::renderOrderBadge((int)$orderId) ?></h3>
            <?= CSRF::getField() ?>
            <input type="hidden" name="order_id" value="<?= (int)$orderId ?>">
            <?php foreach ($returnData['items'] as $item): ?>
              <label class="order-return-line">
                <span><?= htmlspecialchars(ReturnRequest::itemLabel($item), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                <input type="number" name="quantities[<?= htmlspecialchars((string)$item['id'], ENT_QUOTES, 'UTF-8') ?>]"
                  min="0" max="<?= (int)$item['remaining_qty'] ?>" step="1" value="0" inputmode="numeric" data-return-quantity>
              </label>
            <?php endforeach; ?>
            <label><?= lang('return_type') ?>
              <select name="request_type">
                <?php foreach (ReturnRequest::TYPES as $type): ?>
                  <option value="<?= $type ?>"><?= lang('return_type_' . $type) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label><?= lang('return_reason') ?><textarea name="reason" maxlength="500" rows="3" required></textarea></label>
            <div class="order-return-actions">
              <button class="btn-view" type="submit"><?= lang('return_request') ?></button>
              <button class="btn-hide-order" type="button" data-return-close><?= lang('pos_back') ?></button>
            </div>
          </form>
        </dialog>
      <?php endforeach; ?>
      <?php if ($orderReturns): ?><script defer src="<?= Asset::url('/Js/returns.js') ?>"></script><?php endif; ?>
    </section>

    <section class="favorites-container container" style="margin-top: 40px; padding: 0 20px 80px;">
        <h2 class="main_title">المنتجات المفضلة</h2>
        <?php
        $favoriteModel = new Favorite();
        $favorites = $favoriteModel->getUserFavorites(Session::get('user_id'));
        ?>
        <div class="products-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 20px; margin-top: 20px;">
            <?php foreach ($favorites as $row): ?>
                <div class="product-card" style="border: 1px solid #eee; padding: 15px; border-radius: 8px; position: relative; text-align: center;">
                    <button class="heart-action-btn" data-product-id="<?= $row['id'] ?>" style="position:absolute; top:10px; right:10px; background:transparent; border:none; cursor:pointer; font-size:1.5rem; color:#ff4757;">
                        <i class="fa-solid fa-heart"></i>
                    </button>
                    <img src="<?= htmlspecialchars(Product::getImageUrl($row['image_url']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" alt="<?= htmlspecialchars($row['title']) ?>" style="width: 100%; max-height: 200px; object-fit: contain;">
                    <div class="card_title_wrapper" style="margin: 10px 0;">
                      <h3 style="font-size: 1.1rem; margin: 0; position:relative; z-index:2;"><?= htmlspecialchars($row['title']) ?></h3>
                    </div>
                    <p style="color: #ff4757; font-weight: bold; margin-bottom: 15px;"><?= Money::formatNumber($row['price']) ?>$</p>
                    <a href="/product?id=<?= $row['id'] ?>" style="display: inline-block; padding: 8px 15px; background: #333; color: #fff; text-decoration: none; border-radius: 4px;">عرض التفاصيل</a>
                </div>
            <?php endforeach; ?>
            <?php if (empty($favorites)): ?>
                <p style="grid-column: 1 / -1; text-align: center; color: #666;">لا توجد منتجات في المفضلة حالياً.</p>
            <?php endif; ?>
        </div>
    </section>
</main>

