import { apiClient } from './apiClient';

export const notificationApi = {
  // API-NOTI-01: Danh sách thông báo (hỗ trợ read_filter: all|unread|read)
  getNotifications: (params = {}) => {
    if (typeof params === 'string') {
      return apiClient.request('GET', `/notifications${params ? `?${params}` : ''}`);
    }
    const q = new URLSearchParams(params).toString();
    return apiClient.request('GET', `/notifications${q ? `?${q}` : ''}`);
  },

  // API-NOTI-02: Đánh dấu 1 thông báo đã đọc
  markRead: (id) => apiClient.request('PATCH', `/notifications/${id}/read`),

  // API-NOTI-03: Đánh dấu tất cả đã đọc
  markAllRead: () => apiClient.request('POST', '/notifications/read-all'),
};
