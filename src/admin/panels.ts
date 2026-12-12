import { extractErrorMessage, post } from '../shared/utils/ajax';
import type { AjaxResponse } from '../shared/types/wordpress';
import { showError, showSuccess } from '../shared/utils/toast';
import { formatDateTime } from './syncAndSettings';

interface StatsData {
  imported_count: number;
  published_count: number;
  last_update: string | null;
  next_run: string | null;
}

interface WebhookConfig {
  enabled: boolean;
  token: string;
  url: string;
  verificationToken?: string;
}

async function runAjax<T>(
  action: string,
  payload: Record<string, unknown>,
  onSuccess: (data: T) => void,
  button?: HTMLButtonElement | null
): Promise<void> {
  if (button) button.disabled = true;
  try {
    const { data } = await post<AjaxResponse<T>>(action, payload);
    if (!data.success) {
      const msg =
        typeof data.data === 'string'
          ? data.data
          : (data.data as { message?: string } | undefined)?.message ||
            data.message ||
            '操作失败';
      throw new Error(msg);
    }
    onSuccess(data.data);
  } catch (error) {
    showError(extractErrorMessage(error, '操作失败'));
  } finally {
    if (button) button.disabled = false;
  }
}

export async function refreshStats(): Promise<void> {
  try {
    const { data } = await post<AjaxResponse<StatsData>>(
      'notion_to_wordpress_get_stats'
    );
    if (!data.success) return;
    const stats = data.data;
    const setText = (sel: string, val: string) => {
      const el = document.querySelector(sel);
      if (el) el.textContent = val;
    };
    const setHtml = (sel: string, val: string) => {
      const el = document.querySelector(sel);
      if (el) el.innerHTML = val;
    };
    setText('.stat-imported-count', String(stats.imported_count || 0));
    setText('.stat-published-count', String(stats.published_count || 0));
    setHtml('.stat-last-update', formatDateTime(stats.last_update));
    setHtml('.stat-next-run', formatDateTime(stats.next_run || '未计划'));
  } catch {
    // initial stats refresh failure should not block page initialization
  }
}

export function initPanels(): void {
  void refreshStats();
  initPerformanceAndAsyncPanels();
  initIndexPanel();
  initLogPanel();
  initWebhookPanel();
}

function initPerformanceAndAsyncPanels(): void {
  const bindSimple = (
    id: string,
    action: string,
    okMsg: string,
    confirm?: string
  ) => {
    const btn = document.getElementById(id) as HTMLButtonElement | null;
    btn?.addEventListener('click', () => {
      if (confirm && !window.confirm(confirm)) return;
      void runAjax(action, {}, () => showSuccess(okMsg), btn);
    });
  };

  bindSimple(
    'refresh-performance-stats',
    'notion_to_wordpress_refresh_performance_stats',
    '性能统计已刷新。'
  );
  bindSimple(
    'reset-performance-stats',
    'notion_to_wordpress_reset_performance_stats',
    '性能统计已重置。',
    '确定要重置性能统计吗？'
  );
  bindSimple(
    'cleanup-queue',
    'notion_to_wordpress_cleanup_queue',
    '队列清理完成。',
    '确定要清理已完成和过期的队列任务吗？'
  );

  const asyncBtn = document.getElementById(
    'refresh-async-status'
  ) as HTMLButtonElement | null;
  asyncBtn?.addEventListener('click', () => {
    void runAjax<{ status: { status?: string }; message?: string }>(
      'notion_to_wordpress_get_async_status',
      {},
      data => {
        const labels: Record<string, string> = {
          idle: '空闲',
          running: '运行中',
          paused: '已暂停',
          error: '错误',
        };
        const status = data.status?.status || 'idle';
        const val = document.querySelector<HTMLElement>(
          '#async-status-container .status-value'
        );
        if (val) val.textContent = labels[status] || status;
        showSuccess(data.message || '异步状态已刷新。');
      },
      asyncBtn
    );
  });
}

function formatStatusValue(value: unknown): string {
  if (typeof value === 'boolean') return value ? '已创建' : '未创建';
  if (value === null || value === undefined) return '-';
  if (typeof value === 'object') return JSON.stringify(value);
  return String(value);
}

function initIndexPanel(): void {
  const refresh = (showNotice = true) => {
    void runAjax<{ status: Record<string, unknown>; message?: string }>(
      'notion_to_wordpress_get_index_status',
      {},
      data => {
        const box = document.getElementById('index-status-container');
        if (box) {
          const list = document.createElement('ul');
          Object.entries(data.status || {}).forEach(([name, value]) => {
            const li = document.createElement('li');
            li.textContent = `${name}: ${formatStatusValue(value)}`;
            list.appendChild(li);
          });
          box.replaceChildren(list);
        }
        if (showNotice) showSuccess(data.message || '索引状态已刷新。');
      }
    );
  };

  document
    .getElementById('refresh-index-status')
    ?.addEventListener('click', () => refresh(true));

  document
    .getElementById('optimize-all-indexes')
    ?.addEventListener('click', () => {
      void runAjax<{ message: string }>(
        'notion_to_wordpress_optimize_all_indexes',
        {},
        data => {
          showSuccess(data.message);
          refresh(false);
        }
      );
    });

  document
    .getElementById('remove-database-indexes')
    ?.addEventListener('click', () => {
      if (!window.confirm('确定要删除插件创建的数据库索引吗？')) return;
      void runAjax<{ message: string }>(
        'notion_to_wordpress_remove_database_indexes',
        {},
        data => {
          showSuccess(data.message);
          refresh(false);
        }
      );
    });

  refresh(false);
}

function initLogPanel(): void {
  const selector = document.getElementById(
    'log-file-selector'
  ) as HTMLSelectElement | null;
  const viewer = document.getElementById(
    'log-viewer'
  ) as HTMLTextAreaElement | null;

  document.getElementById('view-log-button')?.addEventListener('click', () => {
    if (!selector?.value || !viewer) {
      showError('请先选择日志文件。');
      return;
    }
    void runAjax<string>(
      'notion_to_wordpress_view_log',
      { file: selector.value },
      content => {
        viewer.value = content;
      }
    );
  });

  document
    .getElementById('clear-logs-button')
    ?.addEventListener('click', () => {
      if (!window.confirm('确定要清除所有日志文件吗？此操作不可恢复。')) {
        return;
      }
      void runAjax<{ message?: string }>(
        'notion_to_wordpress_clear_logs',
        {},
        data => {
          if (viewer) viewer.value = '';
          selector?.replaceChildren();
          showSuccess(data.message || '日志已清除。');
        }
      );
    });
}

function initWebhookPanel(): void {
  const enabledBox = document.getElementById(
    'webhook_enabled'
  ) as HTMLInputElement | null;
  const settingsBox = document.getElementById('webhook-settings');
  const urlInput = document.getElementById(
    'webhook_url'
  ) as HTMLInputElement | null;
  const verifyInput = document.getElementById(
    'verification_token'
  ) as HTMLInputElement | null;
  const refreshBtn = document.getElementById(
    'refresh-verification-token'
  ) as HTMLButtonElement | null;

  enabledBox?.addEventListener('change', () => {
    settingsBox?.classList.toggle('notion-wp-hidden', !enabledBox.checked);
  });

  refreshBtn?.addEventListener('click', () => {
    void runAjax<{ verification_token?: string }>(
      'notion_to_wordpress_refresh_verification_token',
      {},
      data => {
        if (verifyInput && data.verification_token !== undefined) {
          verifyInput.value = data.verification_token;
        }
        showSuccess('验证令牌已刷新');
      },
      refreshBtn
    );
  });

  if (enabledBox || settingsBox || urlInput) {
    void post<AjaxResponse<WebhookConfig>>(
      'notion_to_wordpress_get_webhook_config'
    )
      .then(({ data }) => {
        if (!data.success) return;
        const cfg = data.data;
        if (enabledBox) enabledBox.checked = Boolean(cfg.enabled);
        if (urlInput && cfg.url) urlInput.value = cfg.url;
        if (verifyInput && cfg.verificationToken !== undefined) {
          verifyInput.value = cfg.verificationToken;
        }
        settingsBox?.classList.toggle('notion-wp-hidden', !cfg.enabled);
      })
      .catch(() => {
        // ignore initial webhook config load errors
      });
  }
}
