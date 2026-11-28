import { defineStore } from 'pinia';
import { notificationApi } from '@/services/notificationApi';

export const useNotificationStore = defineStore('notifications', {
  state: () => ({
    items: [],
    unreadCount: 0,
    loading: false,
    pollTimer: null,
  }),
  actions: {
    async fetchNotifications(params = { page_size: 10 }) {
      this.loading = true;
      try {
        const res = await notificationApi.getNotifications(params);
        const data = res?.data || {};
        this.items = data.items || [];
        this.unreadCount = Number(data.unread_count ?? 0);
        return data;
      } catch {
        return null;
      } finally {
        this.loading = false;
      }
    },

    async markRead(id) {
      try {
        await notificationApi.markRead(id);
        const target = this.items.find((n) => n.id === id);
        if (target && !target.is_read) {
          target.is_read = true;
          target.read_at = new Date().toISOString();
          this.unreadCount = Math.max(0, this.unreadCount - 1);
        }
      } catch {
        // ignore
      }
    },

    async markAllRead() {
      try {
        await notificationApi.markAllRead();
        this.items.forEach((n) => {
          n.is_read = true;
          n.read_at = n.read_at || new Date().toISOString();
        });
        this.unreadCount = 0;
      } catch {
        // ignore
      }
    },

    startPolling(intervalMs = 30000) {
      this.stopPolling();
      this.fetchNotifications({ page_size: 10 });
      this.pollTimer = setInterval(() => {
        this.fetchNotifications({ page_size: 10 });
      }, intervalMs);
    },

    stopPolling() {
      if (this.pollTimer) {
        clearInterval(this.pollTimer);
        this.pollTimer = null;
      }
    },

    reset() {
      this.stopPolling();
      this.items = [];
      this.unreadCount = 0;
    },
  },
});
