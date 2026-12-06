<label class="form-group">
          <span><?= $adminEscape(lang('pos_cost_price')) ?></span>
          <input type="number" name="cost_price" min="0" max="99999999.99" step="0.01" value="<?= Money::formatNumber($costPrice ?? null) ?>">
        </label>
