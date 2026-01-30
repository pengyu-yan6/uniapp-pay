<template>
  <view class="container">
    <view class="filter-box">
      <view class="filter-row">
        <picker mode="date" @change="onStartDateChange">
          <view class="picker">开始日期：{{ startDate || '未选择' }}</view>
        </picker>
        <picker mode="date" @change="onEndDateChange">
          <view class="picker">结束日期：{{ endDate || '未选择' }}</view>
        </picker>
      </view>
      <view class="filter-row">
        <picker mode="selector" :range="payTypes" range-key="label" @change="onPayTypeChange">
          <view class="picker">支付方式：{{ currentPayTypeLabel }}</view>
        </picker>
        <button class="btn-filter" @click="loadBills">查询</button>
      </view>
    </view>

    <scroll-view scroll-y class="list">
      <view v-for="item in list" :key="item.id" class="bill-item">
        <view class="row">
          <text class="subject">{{ item.subject || item.type }}</text>
          <text class="amount">￥{{ item.amount }}</text>
        </view>
        <view class="row small">
          <text>订单号：{{ item.trade_no }}</text>
        </view>
        <view class="row small">
          <text>支付方式：{{ item.type === 'alipay' ? '支付宝' : '微信' }}</text>
          <text class="status" :class="{'paid': item.status === 1}">
            {{ item.status === 1 ? '已支付' : '未支付' }}
          </text>
        </view>
        <view class="row small" v-if="item.paid_at">
          <text>支付时间：{{ item.paid_at }}</text>
        </view>
        <view class="row small">
          <text>创建时间：{{ item.created_at }}</text>
        </view>
      </view>
      <view v-if="list.length === 0" class="empty">暂无账单</view>
    </scroll-view>
  </view>
</template>

<script>
import { request } from '@/utils/request.js'

export default {
  data() {
    return {
      list: [],
      startDate: '',
      endDate: '',
      payTypes: [
        { value: '', label: '全部' },
        { value: 'alipay', label: '支付宝' },
        { value: 'wxpay', label: '微信' }
      ],
      currentPayTypeIndex: 0
    }
  },
  computed: {
    currentPayType() {
      return this.payTypes[this.currentPayTypeIndex].value
    },
    currentPayTypeLabel() {
      return this.payTypes[this.currentPayTypeIndex].label
    }
  },
  methods: {
    onStartDateChange(e) {
      this.startDate = e.detail.value
    },
    onEndDateChange(e) {
      this.endDate = e.detail.value
    },
    onPayTypeChange(e) {
      this.currentPayTypeIndex = Number(e.detail.value)
    },
    async loadBills() {
      try {
        const params = {
          page: 1,
          page_size: 50
        }
        if (this.startDate) params.start_date = this.startDate
        if (this.endDate) params.end_date = this.endDate
        if (this.currentPayType) params.type = this.currentPayType
        
        const data = await request('list_bills', params, 'GET')
        this.list = data.list || []
      } catch (e) {}
    }
  },
  onShow() {
    this.loadBills()
  }
}
</script>

<style>
.container {
  min-height: 100vh;
  background: #f5f7fa;
  padding: 30rpx;
  padding-bottom: 120rpx;
  display: flex;
  flex-direction: column;
}

.filter-box {
  background: #ffffff;
  padding: 32rpx;
  border-radius: 24rpx;
  margin-bottom: 24rpx;
  box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.08);
}

.filter-row {
  display: flex;
  flex-direction: row;
  gap: 16rpx;
  margin-bottom: 20rpx;
}

.filter-row:last-child {
  margin-bottom: 0;
}

.picker {
  flex: 1;
  padding: 20rpx;
  background: #f5f7fa;
  border-radius: 12rpx;
  font-size: 28rpx;
  color: #303133;
  border: 1rpx solid #e4e7ed;
}

.btn-filter {
  padding: 20rpx 40rpx;
  background: linear-gradient(135deg, #409eff 0%, #66b1ff 100%);
  color: #ffffff;
  border-radius: 12rpx;
  font-size: 28rpx;
  font-weight: 600;
  border: none;
  box-shadow: 0 4rpx 12rpx rgba(64, 158, 255, 0.3);
}

.list {
  flex: 1;
}

.bill-item {
  background: #ffffff;
  padding: 32rpx;
  border-radius: 24rpx;
  margin-bottom: 24rpx;
  box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.08);
}

.row {
  display: flex;
  flex-direction: row;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 16rpx;
}

.row:last-child {
  margin-bottom: 0;
}

.subject {
  font-weight: 600;
  font-size: 32rpx;
  color: #303133;
}

.amount {
  color: #f56c6c;
  font-size: 36rpx;
  font-weight: 700;
}

.small {
  font-size: 26rpx;
  color: #909399;
}

.status {
  padding: 6rpx 16rpx;
  background: #f5f7fa;
  color: #909399;
  border-radius: 8rpx;
  font-size: 24rpx;
}

.status.paid {
  background: #f0f9ff;
  color: #67c23a;
}

.empty {
  text-align: center;
  padding: 80rpx 40rpx;
  color: #909399;
  font-size: 28rpx;
}
</style>
