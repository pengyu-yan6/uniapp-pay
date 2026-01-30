<template>
  <view class="container">
    <view class="title">商户登录</view>

    <!-- 登录方式切换 -->
    <view class="tabs">
      <view
        :class="['tab', loginType === 'password' ? 'active' : '']"
        @click="loginType = 'password'"
      >
        账号密码登录
      </view>
      <view
        :class="['tab', loginType === 'sms' ? 'active' : '']"
        @click="loginType = 'sms'"
      >
        手机验证码登录
      </view>
    </view>

    <view class="form">
      <!-- 手机号输入 -->
      <input
        class="input"
        v-model="mobile"
        placeholder="手机号"
      />

      <!-- 密码登录方式 -->
      <view v-if="loginType === 'password'">
        <input
          class="input"
          v-model="password"
          placeholder="密码"
          password
        />
      </view>

      <!-- 验证码登录方式 -->
      <view v-if="loginType === 'sms'">
        <view class="sms-row">
          <input
            class="input sms"
            v-model="smsCode"
            placeholder="短信验证码"
          />
          <button
            class="btn-sms"
            :disabled="smsCountdown>0"
            @click="sendSms"
          >
            {{ smsCountdown>0 ? smsCountdown + 's' : '获取验证码' }}
          </button>
        </view>
      </view>

      <button class="btn-primary" @click="onLogin">
        登录
      </button>

      <!-- 注册账号链接 -->
      <view class="register-link" @click="goRegister">
        <text class="register-text">注册账号</text>
      </view>
      
      <!-- 调试信息 -->
      <view class="debug-info" v-if="debugInfo">
        <text class="debug-title">调试信息：</text>
        <text class="debug-text">{{ debugInfo }}</text>
      </view>
    </view>
  </view>
</template>

<script>
import { request } from '@/utils/request.js'
import { API_BASE } from '@/utils/config.js'

export default {
  data() {
    return {
      loginType: 'password', // password | sms
      mobile: '',
      password: '',
      smsCode: '',
      smsCountdown: 0,
      timer: null,
      debugInfo: ''
    }
  },
  onLoad() {
    // 显示当前 API 地址（调试用）
    this.debugInfo = `API地址: ${API_BASE}`
    console.log('API_BASE:', API_BASE)
  },
  methods: {
    async request(action, data) {
      try {
        return await request(action, data, 'POST', false) // 登录注册不需要 token
      } catch (err) {
        console.error('Request Error:', err)
        // 显示详细错误信息
        if (err.errMsg) {
          this.debugInfo = `错误: ${err.errMsg}\n请检查:\n1. API地址是否正确\n2. 服务器是否运行\n3. 网络连接`
        } else if (err.msg) {
          this.debugInfo = `错误: ${err.msg}`
        } else if (typeof err === 'string') {
          this.debugInfo = `错误: ${err.slice(0, 200)}`
        } else if (err && err.raw) {
          this.debugInfo = `错误: ${err.msg || '非JSON返回'}\n片段: ${(err.raw || '').slice(0, 200)}`
        }
        throw err
      }
    },
    async sendSms() {
      if (!this.mobile) {
        uni.showToast({ title: '请输入手机号', icon: 'none' })
        return
      }
      // 验证手机号格式
      if (!/^1[3-9]\d{9}$/.test(this.mobile)) {
        uni.showToast({ title: '手机号格式不正确', icon: 'none' })
        return
      }
      
      this.debugInfo = '正在发送验证码...'
      try {
        const data = await this.request('send_sms', { mobile: this.mobile, scene: 'login' })
        this.debugInfo = data.code ? `验证码（测试）: ${data.code}` : '验证码已发送到手机，请查收'
        this.smsCountdown = 60
        this.timer && clearInterval(this.timer)
        this.timer = setInterval(() => {
          if (this.smsCountdown <= 0) {
            clearInterval(this.timer)
            this.timer = null
          } else {
            this.smsCountdown--
          }
        }, 1000)
        if (data.code) {
          uni.showToast({ title: `验证码（测试）: ${data.code}`, icon: 'none', duration: 5000 })
        } else {
          uni.showToast({ title: '验证码已发送到手机，请查收', icon: 'success' })
        }
      } catch (e) {
        console.error('Send SMS Error:', e)
      }
    },
    async onLogin() {
      if (!this.mobile) {
        uni.showToast({ title: '请输入手机号', icon: 'none' })
        return
      }

      try {
        let data
        if (this.loginType === 'password') {
          // 账号密码登录
          if (!this.password) {
            uni.showToast({ title: '请输入密码', icon: 'none' })
            return
          }
          data = await this.request('login', {
            mobile: this.mobile,
            password: this.password
          })
        } else {
          // 手机验证码登录
          if (!this.smsCode) {
            uni.showToast({ title: '请输入验证码', icon: 'none' })
            return
          }
          data = await this.request('login_by_sms', {
            mobile: this.mobile,
            sms_code: this.smsCode
          })
        }
        uni.setStorageSync('token', data.token)
        uni.reLaunch({ url: '/pages/index/index' })
      } catch (e) {
        console.error('Login Error:', e)
      }
    },
    goRegister() {
      uni.navigateTo({ url: '/pages/register/register' })
    }
  },
  onUnload() {
    this.timer && clearInterval(this.timer)
  }
}
</script>

<style>
.container {
  padding: 40rpx;
  min-height: 100vh;
  background-color: #f5f5f5;
  box-sizing: border-box;
}
.title {
  font-size: 40rpx;
  font-weight: bold;
  margin-bottom: 40rpx;
  text-align: center;
  color: #333;
}

/* 顶部 tab */
.tabs {
  display: flex;
  flex-direction: row;
  background: #fff;
  border-radius: 8rpx;
  overflow: hidden;
  margin-bottom: 40rpx;
}
.tab {
  flex: 1;
  text-align: center;
  padding: 20rpx 0;
  font-size: 28rpx;
  color: #606266;
}
.tab.active {
  background-color: #409eff;
  color: #fff;
  font-weight: 500;
}

.form {
  display: flex;
  flex-direction: column;
  width: 100%;
}
.input {
  width: 100%;
  height: 88rpx;
  background: #fff;
  padding: 0 24rpx;
  border-radius: 8rpx;
  margin-bottom: 30rpx;
  border: 1px solid #e4e7ed;
  box-sizing: border-box;
  font-size: 28rpx;
  color: #333;
}
.input::placeholder {
  color: #909399;
}
.sms-row {
  display: flex;
  flex-direction: row;
  align-items: center;
  width: 100%;
  margin-bottom: 30rpx;
}
.sms-row .sms {
  flex: 1;
  height: 88rpx;
  background: #fff;
  padding: 0 24rpx;
  border-radius: 8rpx;
  border: 1px solid #e4e7ed;
  box-sizing: border-box;
  font-size: 28rpx;
  color: #333;
  margin-bottom: 0;
}
.btn-sms {
  margin-left: 20rpx;
  padding: 0 30rpx;
  height: 88rpx;
  line-height: 88rpx;
  background: #409eff;
  color: #fff;
  border-radius: 8rpx;
  font-size: 26rpx;
  border: none;
  white-space: nowrap;
  flex-shrink: 0;
}
.btn-sms:disabled {
  background: #c0c4cc;
  color: #fff;
}
.btn-primary {
  width: 100%;
  height: 88rpx;
  line-height: 88rpx;
  background: #409eff;
  color: #fff;
  border-radius: 8rpx;
  text-align: center;
  margin-top: 20rpx;
  border: none;
  font-size: 32rpx;
  font-weight: 500;
}

/* 注册账号链接 */
.register-link {
  text-align: center;
  margin-top: 20rpx;
}
.register-text {
  color: #909399;
  font-size: 26rpx;
}

/* 调试信息 */
.debug-info {
  margin-top: 30rpx;
  padding: 20rpx;
  background: #fff3cd;
  border-radius: 8rpx;
  border: 1px solid #ffc107;
}
.debug-title {
  font-weight: bold;
  color: #856404;
  display: block;
  margin-bottom: 10rpx;
}
.debug-text {
  font-size: 24rpx;
  color: #856404;
  line-height: 1.6;
  white-space: pre-wrap;
  word-break: break-all;
}
</style>
