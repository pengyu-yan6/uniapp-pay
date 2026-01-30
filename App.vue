<template>
  <view class="app-root">
    <slot />
  </view>
</template>

<script>
export default {
  onLaunch() {
    console.log('YPayCashier uniapp launch')
  }
}
</script>

<style>
.app-root {
  min-height: 100%;
  background-color: #f5f5f5;
}
</style>

