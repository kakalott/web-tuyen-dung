<template>
  <div class="noti-bell-wrap" ref="wrapRef">
    <button type="button" @click="toggleDropdown" class="bell-btn" aria-label="Thông báo">
      <span>🔔 Thông báo</span>
      <span v-if="store.unreadCount > 0" class="unread-badge">
        {{ store.unreadCount > 99 ? '99+' : store.unreadCount }}
      </span>
    </button>

    <div v-if="open" class="noti-dropdown">
      <div class="dropdown-header">
        <strong>Thông báo mới</strong>
        <button
          v-if="store.unreadCount > 0"
          type="button"
          @click="store.markAllRead()"
          class="btn-mark-all"
        >
          Đọc tất cả
        </button>
      </div>

      <div v-if="store.loading && !store.items.length" class="dropdown-empty">
        Đang tải thông báo...
      </div>
      <div v-else-if="!store.items.length" class="dropdown-empty">
        Chưa có thông báo nào.
      </div>
      <div v-else class="dropdown-list">
        <div
          v-for="noti in store.items.slice(0, 8)"
          :key="noti.id"
          :class="['dropdown-item', { unread: !noti.is_read }]"
          @click="handleItemClick(noti)"
        >
          <p class="item-text">{{ noti.content }}</p>
          <span class="item-time">{{ formatDate(noti.created_at) }}</span>
        </div>
      </div>

      <div class="dropdown-footer">
        <router-link :to="allNotificationsRoute" @click="open = false" class="view-all-link">
          Xem tất cả thông báo →
        </router-link>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/authStore';
import { useNotificationStore } from '@/stores/notificationStore';
import { resolveNotificationRoute } from '@/utils/notificationRouter';

const router = useRouter();
const authStore = useAuthStore();
const store = useNotificationStore();

const open = ref(false);
const wrapRef = ref(null);

const allNotificationsRoute = computed(() => {
  const role = authStore.role || authStore.user?.role || 'candidate';
  if (role === 'admin') return '/admin/notifications';
  if (role === 'company') return '/company/notifications';
  return '/candidate/notifications';
});

const toggleDropdown = async () => {
  open.value = !open.value;
  if (open.value) {
    await store.fetchNotifications({ page_size: 10 });
  }
};

const handleItemClick = async (noti) => {
  if (!noti.is_read) {
    await store.markRead(noti.id);
  }
  open.value = false;
  const role = authStore.role || authStore.user?.role || 'candidate';
  const target = resolveNotificationRoute(noti, role);
  if (target) {
    router.push(target);
  }
};

const handleOutsideClick = (e) => {
  if (wrapRef.value && !wrapRef.value.contains(e.target)) {
    open.value = false;
  }
};

const formatDate = (iso) => (iso ? new Date(iso).toLocaleString('vi-VN') : '');

onMounted(() => {
  store.startPolling(30000);
  document.addEventListener('click', handleOutsideClick);
});

onUnmounted(() => {
  store.stopPolling();
  document.removeEventListener('click', handleOutsideClick);
});
</script>

<style scoped>
.noti-bell-wrap {
  position: relative;
  display: inline-block;
}

.bell-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  color: #334155;
  padding: 0.4rem 0.75rem;
  border-radius: 9999px;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
}

.bell-btn:hover {
  background: #f1f5f9;
}

.unread-badge {
  background: #dc2626;
  color: #ffffff;
  font-size: 0.72rem;
  font-weight: 700;
  padding: 0.1rem 0.45rem;
  border-radius: 9999px;
  line-height: 1.2;
}

.noti-dropdown {
  position: absolute;
  right: 0;
  top: calc(100% + 0.5rem);
  width: 340px;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 0.5rem;
  box-shadow: 0 12px 24px rgba(15, 23, 42, 0.14);
  z-index: 80;
  overflow: hidden;
}

.dropdown-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.75rem 1rem;
  border-bottom: 1px solid #f1f5f9;
  font-size: 0.875rem;
  color: #0f172a;
}

.btn-mark-all {
  background: none;
  border: none;
  color: #0284c7;
  font-size: 0.78rem;
  font-weight: 600;
  cursor: pointer;
}

.dropdown-empty {
  padding: 1.5rem 1rem;
  text-align: center;
  font-size: 0.85rem;
  color: #94a3b8;
}

.dropdown-list {
  max-height: 320px;
  overflow-y: auto;
}

.dropdown-item {
  padding: 0.75rem 1rem;
  border-bottom: 1px solid #f1f5f9;
  cursor: pointer;
}

.dropdown-item:hover {
  background: #f8fafc;
}

.dropdown-item.unread {
  background: #f0f9ff;
}

.item-text {
  margin: 0 0 0.25rem;
  font-size: 0.82rem;
  color: #1e293b;
  line-height: 1.4;
}

.item-time {
  font-size: 0.72rem;
  color: #64748b;
}

.dropdown-footer {
  padding: 0.65rem 1rem;
  text-align: center;
  background: #f8fafc;
  border-top: 1px solid #e2e8f0;
}

.view-all-link {
  font-size: 0.8rem;
  font-weight: 600;
  color: #0284c7;
  text-decoration: none;
}
</style>
