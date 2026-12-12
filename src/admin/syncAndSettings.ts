import { extractErrorMessage, post } from '../shared/utils/ajax';
import type { AjaxResponse } from '../shared/types/wordpress';
import { showError, showInfo, showSuccess } from '../shared/utils/toast';

interface RecommendationData {
  performance_level: string;
  performance_label: string;
  performance_config: Record<string, string | number>;
  field_template: string;
  field_template_label: string;
  field_mapping: Record<string, string>;
  reason: string[];
}

function debounce<T extends (...args: never[]) => void>(
  fn: T,
  wait: number
): (...args: Parameters<T>) => void {
  let timer: ReturnType<typeof setTimeout> | null = null;
  return (...args: Parameters<T>) => {
    if (timer) clearTimeout(timer);
    timer = setTimeout(() => fn(...args), wait);
  };
}

export function formatDateTime(value: string | null): string {
  if (!value) return '从未';
  const space = value.indexOf(' ');
  return space > 0
    ? `${value.slice(0, space)}<br>${value.slice(space + 1)}`
    : value;
}

function updateProgress(percentage: number, stepText?: string): void {
  const box = document.getElementById('sync-progress');
  if (!box) return;
  box.classList.remove('notion-wp-hidden');
  box.style.display = 'block';

  const fill = box.querySelector<HTMLElement>('.progress-fill');
  const step = box.querySelector<HTMLElement>('.current-step');
  const pct = box.querySelector<HTMLElement>('.progress-percentage');

  if (fill) fill.style.width = `${percentage}%`;
  if (step && stepText) step.textContent = stepText;
  if (pct) pct.textContent = `${Math.round(percentage)}%`;
}

function hideProgress(): void {
  const box = document.getElementById('sync-progress');
  if (!box) return;
  box.style.display = 'none';
  box.classList.add('notion-wp-hidden');

  const fill = box.querySelector<HTMLElement>('.progress-fill');
  const step = box.querySelector<HTMLElement>('.current-step');
  const pct = box.querySelector<HTMLElement>('.progress-percentage');

  if (fill) fill.style.width = '0%';
  if (step) step.textContent = '准备同步...';
  if (pct) pct.textContent = '0%';
}

function validateCredentialInput(
  input: HTMLInputElement,
  type: 'api-key' | 'database-id'
): void {
  const val = input.value.trim();
  let level: 'success' | 'warning' | 'error' = 'error';
  let message = '';

  if (type === 'api-key') {
    if (!val) {
      message = 'API密钥不能为空';
    } else if (val.length < 30 || val.length > 80) {
      message = 'API密钥长度可能不正确，请检查是否完整';
      level = 'warning';
    } else if (!/^[a-zA-Z0-9_-]+$/.test(val)) {
      message = 'API密钥格式可能不正确，应只包含字母、数字、下划线和连字符';
      level = 'warning';
    } else {
      message = 'API密钥格式正确';
      level = 'success';
    }
  } else {
    if (!val) {
      message = '数据库ID不能为空';
    } else if (val.length !== 32) {
      message = '数据库ID长度应为32位字符';
    } else if (!/^[a-f0-9]{32}$/i.test(val)) {
      message = '数据库ID格式不正确，应为32位十六进制字符';
    } else {
      message = '数据库ID格式正确';
      level = 'success';
    }
  }

  const container = input.closest('.input-with-validation');
  const feedback = container?.querySelector<HTMLElement>(
    '.validation-feedback'
  );
  if (feedback) {
    feedback.className = `validation-feedback ${level}`;
    feedback.textContent = message;
  }
  input.classList.remove('valid', 'invalid', 'warning');
  input.classList.add(
    level === 'success' ? 'valid' : level === 'warning' ? 'warning' : 'invalid'
  );
}

function setButtonLoading(
  btn: HTMLButtonElement,
  loading: boolean,
  loadingText = '处理中...'
): void {
  if (loading) {
    if (!btn.dataset.originalHtml) {
      btn.dataset.originalHtml = btn.innerHTML;
    }
    btn.disabled = true;
    btn.classList.add('loading');
    btn.innerHTML = `<span class="spinner is-active"></span> ${loadingText}`;
  } else {
    btn.disabled = false;
    btn.classList.remove('loading');
    if (btn.dataset.originalHtml !== undefined) {
      btn.innerHTML = btn.dataset.originalHtml;
      delete btn.dataset.originalHtml;
    }
  }
}

export function initSettingsAndSync(
  activateTab: (tabId: string, focusPanel: boolean) => void,
  onSyncComplete: () => void
): void {
  bindSettingsForm();
  bindFieldTemplateJump(activateTab);
  bindConnectionTest();
  bindRecommendations();
  bindPasswordToggle();
  bindCustomFields();
  bindCdnToggle();
  bindClipboardButtons();
  bindSyncButtons(onSyncComplete);
}

function bindSettingsForm(): void {
  const form = document.getElementById(
    'notion-to-wordpress-settings-form'
  ) as HTMLFormElement | null;
  if (!form) return;

  const apiKeyInput = document.getElementById(
    'notion_to_wordpress_api_key'
  ) as HTMLInputElement | null;
  const dbIdInput = document.getElementById(
    'notion_to_wordpress_database_id'
  ) as HTMLInputElement | null;

  if (apiKeyInput) {
    const validate = debounce(
      () => validateCredentialInput(apiKeyInput, 'api-key'),
      500
    );
    apiKeyInput.addEventListener('input', validate);
    apiKeyInput.addEventListener('blur', validate);
  }
  if (dbIdInput) {
    const validate = debounce(
      () => validateCredentialInput(dbIdInput, 'database-id'),
      500
    );
    dbIdInput.addEventListener('input', validate);
    dbIdInput.addEventListener('blur', validate);
  }

  let initialLang = (
    document.getElementById('plugin_language') as HTMLSelectElement | null
  )?.value;
  let initialWebhook = Boolean(
    (document.getElementById('webhook_enabled') as HTMLInputElement | null)
      ?.checked
  );

  form.addEventListener('submit', async event => {
    event.preventDefault();
    const submitBtn = document.getElementById(
      'notion-save-settings'
    ) as HTMLButtonElement | null;
    if (!submitBtn || submitBtn.disabled) return;

    if (!apiKeyInput?.value || !dbIdInput?.value) {
      showError('请填写必填字段');
      if (!apiKeyInput?.value) apiKeyInput?.classList.add('error');
      if (!dbIdInput?.value) dbIdInput?.classList.add('error');
      setTimeout(() => {
        document
          .querySelectorAll('.error')
          .forEach(el => el.classList.remove('error'));
      }, 2000);
      return;
    }

    const newLang = (
      document.getElementById('plugin_language') as HTMLSelectElement | null
    )?.value;
    const newWebhook = Boolean(
      (document.getElementById('webhook_enabled') as HTMLInputElement | null)
        ?.checked
    );

    setButtonLoading(submitBtn, true, '保存中...');
    try {
      const formData = new FormData(form);
      const { data } = await post<AjaxResponse<{ message?: string }>>(
        'notion_to_wordpress_save_settings',
        {},
        { formData, timeout: 30000 }
      );
      if (!data.success) {
        throw new Error(data.data?.message || data.message || '保存失败');
      }

      const langChanged = initialLang !== newLang;
      const webhookChanged = initialWebhook !== newWebhook;
      if (langChanged || webhookChanged) {
        const reasons: string[] = [];
        if (langChanged) reasons.push('语言设置');
        if (webhookChanged) reasons.push('Webhook设置');
        showSuccess(
          `设置保存成功！页面即将刷新以应用${reasons.join('和')}变更...`
        );
        setTimeout(() => window.location.reload(), 2000);
      } else {
        showSuccess(data.data?.message || '设置保存成功');
        initialLang = newLang;
        initialWebhook = newWebhook;
      }
    } catch (error) {
      showError(`保存失败: ${extractErrorMessage(error, '保存失败')}`);
    } finally {
      setButtonLoading(submitBtn, false);
    }
  });

  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
      event.preventDefault();
      form.requestSubmit();
    }
  });
}

function bindFieldTemplateJump(
  activateTab: (tabId: string, focusPanel: boolean) => void
): void {
  const template = document.getElementById(
    'field_template'
  ) as HTMLSelectElement | null;
  template?.addEventListener('change', () => {
    if (template.value === 'custom') {
      activateTab('field-mapping', true);
      document.getElementById('mapping_title')?.focus();
      showInfo('已切换到字段映射，请完成配置后保存设置。');
    }
  });

  const perf = document.getElementById(
    'performance_level'
  ) as HTMLSelectElement | null;
  perf?.addEventListener('change', () => {
    if (perf.value === 'custom') {
      activateTab('performance-config', true);
      document.getElementById('api_page_size')?.focus();
      showInfo('已切换到性能配置，请完成参数配置后保存设置。');
    }
  });
}

function bindConnectionTest(): void {
  const btn = document.getElementById(
    'notion-test-connection'
  ) as HTMLButtonElement | null;
  if (!btn) return;

  btn.addEventListener('click', async () => {
    const apiKey = (
      document.getElementById(
        'notion_to_wordpress_api_key'
      ) as HTMLInputElement | null
    )?.value.trim();
    const databaseId = (
      document.getElementById(
        'notion_to_wordpress_database_id'
      ) as HTMLInputElement | null
    )?.value.trim();

    if (!apiKey || !databaseId) {
      showError('请输入 API 密钥和数据库 ID。');
      return;
    }

    const original = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = window.notionToWp?.i18n?.testing || '测试中...';
    try {
      const { data } = await post<AjaxResponse<{ message?: string }>>(
        'notion_to_wordpress_test_connection',
        { api_key: apiKey, database_id: databaseId }
      );
      if (!data.success) {
        throw new Error(data.data?.message || '连接测试失败');
      }
      showSuccess(data.data?.message || '连接测试成功');
    } catch (error) {
      showError(extractErrorMessage(error, '连接测试失败'));
    } finally {
      btn.disabled = false;
      btn.innerHTML = original;
    }
  });
}

function bindRecommendations(): void {
  const btn = document.getElementById(
    'get-smart-recommendations'
  ) as HTMLButtonElement | null;
  const container = document.getElementById('recommendations-result');
  if (!btn || !container) return;

  btn.addEventListener('click', async () => {
    btn.disabled = true;
    const original = btn.textContent || '获取配置建议';
    btn.textContent = '分析中...';
    try {
      const { data } = await post<AjaxResponse<RecommendationData>>(
        'notion_to_wordpress_get_smart_recommendations'
      );
      if (!data.success) {
        throw new Error(String(data.data || '获取推荐配置失败'));
      }
      renderRecommendations(container, data.data);
    } catch (error) {
      container.replaceChildren();
      container.classList.remove('notion-wp-hidden');
      showError(extractErrorMessage(error, '获取推荐配置失败'));
    } finally {
      btn.disabled = false;
      btn.textContent = original;
    }
  });
}

function renderRecommendations(
  container: HTMLElement,
  data: RecommendationData
): void {
  const notice = document.createElement('div');
  notice.className = 'notice notice-info';
  const heading = document.createElement('h4');
  heading.textContent = '💡 智能推荐结果';
  notice.appendChild(heading);

  const addLine = (label: string, value: string) => {
    const p = document.createElement('p');
    const strong = document.createElement('strong');
    strong.textContent = `${label}：`;
    p.append(strong, document.createTextNode(value));
    notice.appendChild(p);
  };
  addLine('推荐性能级别', data.performance_label);
  addLine('推荐字段模板', data.field_template_label);

  if (data.reason.length > 0) {
    const ul = document.createElement('ul');
    data.reason.forEach(r => {
      const li = document.createElement('li');
      li.textContent = r;
      ul.appendChild(li);
    });
    notice.appendChild(ul);
  }

  const apply = document.createElement('button');
  apply.type = 'button';
  apply.id = 'apply-recommendations';
  apply.className = 'button button-primary notion-wp-apply-recommendations';
  apply.textContent = '应用推荐配置';
  apply.addEventListener('click', () => {
    setControlValueById('performance_level', data.performance_level);
    setControlValueById('field_template', data.field_template);
    Object.entries(data.performance_config).forEach(([name, value]) =>
      setControlValueByName(name, value)
    );
    Object.entries(data.field_mapping).forEach(([name, value]) =>
      setControlValueByName(`field_mapping[${name}]`, value)
    );
    apply.disabled = true;
    apply.textContent = '已应用，请保存设置';
    showSuccess('推荐配置已应用，请点击“保存所有设置”使其生效。');
  });
  notice.appendChild(apply);
  container.replaceChildren(notice);
  container.classList.remove('notion-wp-hidden');
}

function setControlValueById(id: string, value: string): void {
  const select = document.getElementById(id) as HTMLSelectElement | null;
  if (!select || !Array.from(select.options).some(o => o.value === value)) {
    return;
  }
  select.value = value;
  select.dispatchEvent(new Event('change', { bubbles: true }));
}

function setControlValueByName(name: string, value: string | number): void {
  const ctrl = document.querySelector<HTMLInputElement | HTMLSelectElement>(
    `[name="${CSS.escape(name)}"]`
  );
  if (!ctrl) return;
  if (ctrl instanceof HTMLInputElement && ctrl.type === 'checkbox') {
    ctrl.checked = Boolean(Number(value));
  } else {
    ctrl.value = String(value);
  }
  ctrl.dispatchEvent(new Event('change', { bubbles: true }));
}

function bindPasswordToggle(): void {
  document
    .querySelectorAll<HTMLButtonElement>('.show-hide-password')
    .forEach(btn => {
      btn.addEventListener('click', () => {
        const input =
          btn.parentElement?.querySelector<HTMLInputElement>('input');
        if (!input) return;
        const reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        btn.setAttribute('aria-pressed', String(reveal));
      });
    });
}

function bindCustomFields(): void {
  const container = document.getElementById('custom-field-mappings');
  const addBtn = document.getElementById('add-custom-field');
  if (!container || !addBtn) return;

  const reindex = () => {
    const rows = Array.from(
      container.querySelectorAll<HTMLElement>('.custom-field-mapping')
    );
    rows.forEach((row, idx) => {
      row
        .querySelectorAll<HTMLInputElement | HTMLSelectElement>('[name]')
        .forEach(ctrl => {
          ctrl.name = ctrl.name.replace(/\[\d+\]/, `[${idx}]`);
        });
      row
        .querySelector<HTMLElement>('.remove-field')
        ?.classList.toggle('notion-wp-hidden', rows.length === 1);
    });
  };

  addBtn.addEventListener('click', () => {
    const tpl = container.querySelector<HTMLElement>('.custom-field-mapping');
    if (!tpl) return;
    const clone = tpl.cloneNode(true) as HTMLElement;
    clone
      .querySelectorAll<HTMLInputElement>('input')
      .forEach(i => (i.value = ''));
    clone
      .querySelectorAll<HTMLSelectElement>('select')
      .forEach(s => (s.selectedIndex = 0));
    container.appendChild(clone);
    reindex();
  });

  container.addEventListener('click', event => {
    const rm = (event.target as Element).closest('.remove-field');
    if (!rm) return;
    if (container.querySelectorAll('.custom-field-mapping').length <= 1) return;
    rm.closest('.custom-field-mapping')?.remove();
    reindex();
  });

  reindex();
}

function bindCdnToggle(): void {
  const provider = document.getElementById(
    'cdn_provider'
  ) as HTMLSelectElement | null;
  const customUrl = document.getElementById(
    'custom_cdn_url'
  ) as HTMLInputElement | null;
  const sync = () => {
    if (!provider || !customUrl) return;
    const isCustom = provider.value === 'custom';
    customUrl.classList.toggle('notion-wp-hidden', !isCustom);
    customUrl.required = isCustom;
  };
  provider?.addEventListener('change', sync);
  sync();
}

function bindClipboardButtons(): void {
  document
    .querySelectorAll<HTMLButtonElement>('.copy-to-clipboard')
    .forEach(btn => {
      btn.addEventListener('click', async () => {
        const selector = btn.dataset.clipboardTarget;
        const target = selector
          ? document.querySelector<HTMLInputElement>(selector)
          : null;
        if (!target?.value) {
          showError('没有可复制的内容。');
          return;
        }
        try {
          await navigator.clipboard.writeText(target.value);
        } catch {
          target.select();
          document.execCommand('copy');
        }
        showSuccess('已复制到剪贴板。');
      });
    });
}

function bindSyncButtons(onSyncComplete: () => void): void {
  let syncing = false;
  const buttons = document.querySelectorAll<HTMLButtonElement>(
    '.notion-wp-sync-btn[data-sync-type]'
  );

  buttons.forEach(btn => {
    const syncType = btn.dataset.syncType === 'full' ? 'full' : 'smart';
    const label = syncType === 'full' ? '完全同步' : '智能同步';
    const confirmMsg =
      btn.dataset.confirm ||
      (syncType === 'full'
        ? window.notionToWp?.i18n?.confirm_full_sync ||
          '确定要执行完全同步吗？（同步所有内容，耗时较长）'
        : window.notionToWp?.i18n?.confirm_smart_sync ||
          '确定要执行智能同步吗？（仅同步有变化的内容）');

    btn.addEventListener('click', async event => {
      event.preventDefault();
      if (syncing) return;

      const apiKey = (
        document.getElementById(
          'notion_to_wordpress_api_key'
        ) as HTMLInputElement | null
      )?.value.trim();
      const dbId = (
        document.getElementById(
          'notion_to_wordpress_database_id'
        ) as HTMLInputElement | null
      )?.value.trim();

      if (!apiKey || !dbId) {
        showError('请先配置API密钥和数据库ID');
        return;
      }
      if (!window.confirm(confirmMsg)) return;

      syncing = true;
      setButtonLoading(btn, true, `${label}中...`);
      updateProgress(0, '正在同步...');
      showInfo(`${label}已开始`);

      try {
        const incremental =
          btn.dataset.incremental !== undefined
            ? btn.dataset.incremental !== 'false'
            : syncType === 'smart';
        const { data } = await post<AjaxResponse<{ message?: string }>>(
          'notion_to_wordpress_manual_sync',
          {
            sync_type: syncType,
            task_id: `sync_${Date.now()}`,
            incremental,
            check_deletions: true,
            batch_size: 10,
          },
          { timeout: 300000 }
        );

        if (!data.success) {
          throw new Error(data.data?.message || data.message || '同步失败');
        }
        updateProgress(100, '同步完成');
        showSuccess(data.data?.message || '同步已完成');
        onSyncComplete();
        setTimeout(hideProgress, 3000);
      } catch (error) {
        const msg = extractErrorMessage(error, '未知错误');
        updateProgress(0, `同步失败: ${msg}`);
        showError(`同步失败: ${msg}`);
        setTimeout(hideProgress, 5000);
      } finally {
        syncing = false;
        setButtonLoading(btn, false);
      }
    });
  });
}
