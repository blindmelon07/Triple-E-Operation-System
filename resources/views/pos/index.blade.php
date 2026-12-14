<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="format-detection" content="telephone=no">
    @include('partials.pwa')
    <title>Tri-E POS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        /* Cross-platform touch optimizations */
        * {
            -webkit-tap-highlight-color: transparent;
            -webkit-touch-callout: none;
        }
        
        /* Prevent pull-to-refresh on mobile */
        body {
            overscroll-behavior-y: contain;
        }
        
        /* Smooth scrolling for all platforms */
        .scroll-smooth {
            -webkit-overflow-scrolling: touch;
            scroll-behavior: smooth;
        }
        
        /* Touch-friendly button states */
        .touch-btn:active {
            transform: scale(0.97);
            opacity: 0.9;
        }
        
        /* Safe area padding for notched devices */
        .safe-area-top {
            padding-top: env(safe-area-inset-top);
        }
        .safe-area-bottom {
            padding-bottom: env(safe-area-inset-bottom);
        }
        
        /* Prevent text selection on UI elements */
        .no-select {
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
            user-select: none;
        }
        
        /* Hide scrollbar but allow scrolling */
        .hide-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .hide-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }

        /* Mobile cart slide animation */
        .cart-slide-enter {
            transform: translateX(100%);
        }
        .cart-slide-enter-active {
            transform: translateX(0);
            transition: transform 0.3s ease-out;
        }
        .cart-slide-leave-active {
            transform: translateX(100%);
            transition: transform 0.3s ease-in;
        }
    </style>
</head>
<body class="bg-gray-50 dark:bg-gray-900 no-select safe-area-top" x-data="posSystem()">
    <div class="min-h-screen min-h-[100dvh]">
        <!-- Header -->
        <header class="bg-white dark:bg-gray-800 shadow-sm border-b border-gray-200 dark:border-gray-700 sticky top-0 z-30">
            <div class="px-3 sm:px-6 py-3 sm:py-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2 sm:gap-4">
                        <h1 class="text-lg sm:text-2xl font-bold text-gray-900 dark:text-white">Tri-E POS</h1>
                        <p class="hidden sm:block text-sm text-gray-600 dark:text-gray-400">Process customer transactions</p>
                    </div>
                    <div class="flex items-center gap-2 sm:gap-4">
                        <span class="hidden sm:block text-sm text-gray-600 dark:text-gray-400" x-text="currentDateTime"></span>

                        @include('partials.pwa-install-button')

                        <!-- Register Status -->
                        <template x-if="registerOpen">
                            <div class="hidden sm:flex items-center gap-2">
                                <span class="px-2 py-1 bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200 text-xs font-medium rounded-full flex items-center gap-1">
                                    <span class="w-2 h-2 bg-green-500 rounded-full animate-pulse"></span>
                                    Register Open
                                </span>
                                <button
                                    @click="openAddCashModal()"
                                    class="px-3 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition touch-btn flex items-center gap-2 text-sm"
                                    title="Add Cash to Drawer"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v6m3-3H9m11 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span class="hidden lg:inline">Add Cash</span>
                                </button>
                                <button
                                    @click="openCloseRegisterModal()"
                                    class="px-3 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition touch-btn flex items-center gap-2 text-sm"
                                    title="Close Register"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                    <span class="hidden lg:inline">Close Register</span>
                                </button>
                            </div>
                        </template>

                        @if($isManager)
                        <!-- Manager: Void Approvals Bell -->
                        <button
                            @click="openVoidApprovalsPanel()"
                            class="relative hidden sm:flex px-3 py-2 bg-orange-500 text-white rounded-lg hover:bg-orange-600 transition touch-btn items-center gap-2"
                            title="Pending Void Requests"
                        >
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span class="hidden lg:inline">Approvals</span>
                            <span
                                x-show="pendingVoidCount > 0"
                                x-text="pendingVoidCount"
                                class="absolute -top-1 -right-1 bg-red-500 text-white text-xs w-5 h-5 rounded-full flex items-center justify-center font-bold animate-pulse"
                            ></span>
                        </button>
                        @endif

                        <!-- Reprint Button -->
                        <button
                            @click="showReprintModal = true"
                            class="hidden sm:flex px-3 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition touch-btn items-center gap-2"
                            title="Reprint Receipt"
                        >
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span class="hidden lg:inline">Reprint</span>
                        </button>

                        @if($canSettleInvoices)
                        <!-- Settle Outstanding Invoice Button -->
                        <button
                            @click="openSettleModal()"
                            class="hidden sm:flex px-3 py-2 bg-teal-600 text-white rounded-lg hover:bg-teal-700 transition touch-btn items-center gap-2"
                            title="Settle Outstanding Invoice"
                        >
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 3H5a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2V5a2 2 0 00-2-2z" />
                            </svg>
                            <span class="hidden lg:inline">Settle Invoice</span>
                        </button>
                        @endif

                        @if($canAddExpense)
                        <!-- Add Expense Button -->
                        <button
                            @click="openExpenseModal()"
                            class="hidden sm:flex px-3 py-2 bg-amber-600 text-white rounded-lg hover:bg-amber-700 transition touch-btn items-center gap-2"
                            title="Record Expense"
                        >
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3v-3m-3 3v-3m12-8v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h10l4 4z" />
                            </svg>
                            <span class="hidden lg:inline">Expense</span>
                        </button>
                        @endif

                        <!-- Mobile Cart Toggle Button -->
                        <button
                            @click="showMobileCart = !showMobileCart"
                            class="lg:hidden relative px-3 py-2 bg-blue-600 text-white rounded-lg touch-btn"
                        >
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span
                                x-show="cart.length > 0"
                                class="absolute -top-1 -right-1 bg-red-500 text-white text-xs w-5 h-5 rounded-full flex items-center justify-center font-bold"
                                x-text="cart.length"
                            ></span>
                        </button>

                        <a href="/" class="px-3 sm:px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition touch-btn text-sm sm:text-base">
                            <span class="hidden sm:inline">Back to Admin</span>
                            <svg class="w-5 h-5 sm:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                            </svg>
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <div class="flex flex-col lg:flex-row h-[calc(100vh-65px)] h-[calc(100dvh-65px)] sm:h-[calc(100vh-89px)] sm:h-[calc(100dvh-89px)]">
            <!-- Products Section -->
            <div class="flex-1 overflow-hidden flex flex-col">
                <!-- Search and Filter Bar -->
                <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 p-3 sm:p-4">
                    <div class="flex flex-col sm:flex-row gap-2 sm:gap-4">
                        <div class="flex-1">
                            <input 
                                type="text" 
                                x-model="searchQuery"
                                @input="filterProducts()"
                                inputmode="search"
                                placeholder="Search products..."
                                class="w-full px-4 py-3 sm:py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base"
                            >
                        </div>
                        <select 
                            x-model="selectedCategory"
                            @change="filterProducts()"
                            class="px-4 py-3 sm:py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                            <option value="">All Categories</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Products Grid -->
                <div class="flex-1 overflow-y-auto scroll-smooth hide-scrollbar p-3 sm:p-6 bg-gray-50 dark:bg-gray-900" :class="{ 'pb-24 lg:pb-6': cart.length > 0 }">
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-2 sm:gap-4">
                        <template x-for="product in filteredProducts" :key="product.id">
                            <button 
                                @click="addToCart(product)"
                                class="bg-white dark:bg-gray-800 rounded-lg p-3 sm:p-4 shadow-sm hover:shadow-md active:shadow-inner transition border border-gray-200 dark:border-gray-700 text-left touch-btn"
                            >
                                <div class="flex flex-col h-full">
                                    <div class="flex-1">
                                        <h3 class="font-semibold text-gray-900 dark:text-white text-xs sm:text-sm mb-1 line-clamp-2" x-text="product.name"></h3>
                                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-2 truncate" x-text="product.category?.name || 'No Category'"></p>
                                    </div>
                                    <div class="flex items-center justify-between mt-2">
                                        <span class="text-sm sm:text-lg font-bold text-blue-600 dark:text-blue-400" x-text="'₱' + parseFloat(product.price).toFixed(2)"></span>
                                        <span class="text-xs hidden sm:inline" 
                                              :class="getAvailableStock(product.id) <= 5 ? 'text-red-600 dark:text-red-400 font-semibold' : 'text-gray-500 dark:text-gray-400'" 
                                              x-text="'Stock: ' + getAvailableStock(product.id)"></span>
                                    </div>
                                </div>
                            </button>
                        </template>
                    </div>
                    <div x-show="filteredProducts.length === 0" class="text-center py-12">
                        <p class="text-gray-500 dark:text-gray-400">No products found</p>
                    </div>
                </div>
                
                <!-- Mobile Bottom Cart Summary Bar -->
                <div 
                    x-show="cart.length > 0"
                    @click="showMobileCart = true"
                    class="lg:hidden fixed bottom-0 left-0 right-0 bg-blue-600 text-white p-4 flex items-center justify-between z-20 safe-area-bottom touch-btn"
                >
                    <div class="flex items-center gap-3">
                        <div class="bg-white/20 rounded-full w-8 h-8 flex items-center justify-center">
                            <span class="font-bold" x-text="cart.length"></span>
                        </div>
                        <span class="font-medium">View Cart</span>
                    </div>
                    <span class="text-xl font-bold" x-text="'₱' + total.toFixed(2)"></span>
                </div>
            </div>

            <!-- Cart Section (Desktop) -->
            <div class="hidden lg:flex w-96 bg-white dark:bg-gray-800 border-l border-gray-200 dark:border-gray-700 flex-col">
                <!-- Cart Header -->
                <div class="p-4 border-b border-gray-200 dark:border-gray-700">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-bold text-gray-900 dark:text-white">Current Sale</h2>
                        <button
                            @click="openCustomItemModal()"
                            class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm rounded-lg transition touch-btn flex items-center gap-1"
                            title="Add Custom Item (not in inventory)"
                        >
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            Custom
                        </button>
                    </div>
                </div>

                <!-- Customer Selection -->
                <div class="p-4 border-b border-gray-200 dark:border-gray-700">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Customer</label>
                    <div class="flex gap-2">
                        <select 
                            x-model="selectedCustomer"
                            class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                        >
                            <option value="">Walk-in Customer</option>
                            <template x-for="customer in customers" :key="customer.id">
                                <option :value="customer.id" x-text="customer.name"></option>
                            </template>
                        </select>
                        <button 
                            @click="showAddCustomerModal = true"
                            class="px-3 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg transition touch-btn"
                            title="Add New Customer"
                        >
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Cart Items -->
                <div class="flex-1 overflow-y-auto scroll-smooth p-4">
                    <template x-if="cart.length === 0">
                        <div class="text-center py-12">
                            <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Cart is empty</p>
                        </div>
                    </template>

                    <div class="space-y-3">
                        <template x-for="(item, index) in cart" :key="index">
                            <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-3 relative">
                                <button 
                                    @click="removeFromCart(index)"
                                    class="absolute top-2 right-2 text-red-500 hover:text-red-700 touch-btn p-1"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                                <div class="flex items-center gap-2 mb-2 pr-6">
                                    <h4 class="font-medium text-gray-900 dark:text-white text-sm" x-text="item.name"></h4>
                                    <span x-show="item.is_manual" class="px-1.5 py-0.5 bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 text-xs rounded font-medium">Custom</span>
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mb-2" x-text="'₱' + parseFloat(item.unit_price).toFixed(2) + ' per ' + item.unit"></p>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <button 
                                            @click="updateQuantity(index, item.unit === 'piece' ? -1 : -0.1)"
                                            class="w-8 h-8 flex items-center justify-center bg-white dark:bg-gray-600 rounded border border-gray-300 dark:border-gray-500 hover:bg-gray-100 dark:hover:bg-gray-500 touch-btn"
                                        >
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4" />
                                            </svg>
                                        </button>
                                        <input
                                            type="number"
                                            :value="item.quantity.toFixed(item.unit === 'piece' ? 0 : 2)"
                                            @change="setQuantity(index, $event.target.value)"
                                            @focus="$event.target.select()"
                                            :step="item.unit === 'piece' ? 1 : 0.1"
                                            min="1"
                                            class="w-16 text-center font-medium dark:text-white text-sm bg-white dark:bg-gray-600 border border-gray-300 dark:border-gray-500 rounded px-1 py-1 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                        >
                                        <button 
                                            @click="updateQuantity(index, item.unit === 'piece' ? 1 : 0.1)"
                                            class="w-8 h-8 flex items-center justify-center bg-white dark:bg-gray-600 rounded border border-gray-300 dark:border-gray-500 hover:bg-gray-100 dark:hover:bg-gray-500 touch-btn"
                                        >
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                            </svg>
                                        </button>
                                    </div>
                                    <div class="text-right">
                                        <span x-show="item.discount > 0" class="block text-xs text-gray-400 line-through" x-text="'₱' + (item.unit_price * item.quantity).toFixed(2)"></span>
                                        <span class="font-bold text-blue-600 dark:text-blue-400" x-text="'₱' + calculateItemPrice(item).toFixed(2)"></span>
                                    </div>
                                </div>
                                <div class="flex items-center justify-end gap-2 mt-2">
                                    <label class="flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400" title="Unchecked: discount is per piece (× quantity). Checked: discount is a flat total for this line.">
                                        <input
                                            type="checkbox"
                                            x-model="item.discountIsFlat"
                                            class="rounded border-gray-300 dark:border-gray-500 text-blue-600 focus:ring-blue-500"
                                        >
                                        flat total
                                    </label>
                                    <label class="text-xs text-gray-500 dark:text-gray-400">Discount</label>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">₱</span>
                                    <input
                                        type="number"
                                        x-model.number="item.discount"
                                        @input="item.discount = Math.max(0, item.discount || 0)"
                                        step="0.01"
                                        min="0"
                                        placeholder="0.00"
                                        class="w-16 text-center text-xs dark:text-white bg-white dark:bg-gray-600 border border-gray-300 dark:border-gray-500 rounded px-1 py-0.5 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                    >
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Cart Summary -->
                <div class="border-t border-gray-200 dark:border-gray-700 p-4 space-y-3">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600 dark:text-gray-400">Subtotal</span>
                        <span class="font-medium dark:text-white" x-text="'₱' + subtotal.toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between text-sm" x-show="discountAmount > 0">
                        <span class="text-gray-600 dark:text-gray-400">Discount</span>
                        <span class="font-medium text-red-600 dark:text-red-400" x-text="'-₱' + discountAmount.toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600 dark:text-gray-400">Tax (0%)</span>
                        <span class="font-medium dark:text-white" x-text="'₱' + tax.toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between text-lg font-bold border-t border-gray-200 dark:border-gray-700 pt-3">
                        <span class="dark:text-white">Total</span>
                        <span class="text-blue-600 dark:text-blue-400" x-text="'₱' + total.toFixed(2)"></span>
                    </div>

                    <!-- Action Buttons -->
                    <div class="space-y-2 pt-2">
                        <button 
                            @click="processPayment()"
                            :disabled="cart.length === 0 || isProcessing"
                            class="w-full bg-blue-600 hover:bg-blue-700 disabled:bg-gray-300 dark:disabled:bg-gray-600 text-white font-semibold py-3 rounded-lg transition touch-btn"
                        >
                            <span x-show="!isProcessing">Complete Sale</span>
                            <span x-show="isProcessing">Processing...</span>
                        </button>
                        <button 
                            @click="showQuotationModal = true"
                            :disabled="cart.length === 0"
                            class="w-full bg-amber-500 hover:bg-amber-600 disabled:bg-gray-300 dark:disabled:bg-gray-600 text-white font-semibold py-3 rounded-lg transition touch-btn flex items-center justify-center gap-2"
                        >
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Create Quotation
                        </button>
                        <button 
                            @click="clearCart()"
                            :disabled="cart.length === 0"
                            class="w-full bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 disabled:bg-gray-100 dark:disabled:bg-gray-800 text-gray-700 dark:text-gray-300 font-semibold py-2 rounded-lg transition touch-btn"
                        >
                            Clear Cart
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Mobile Cart Slide-over -->
            <div 
                x-show="showMobileCart"
                x-cloak
                class="lg:hidden fixed inset-0 z-40"
                @keydown.escape.window="showMobileCart = false"
            >
                <!-- Backdrop -->
                <div 
                    x-show="showMobileCart"
                    x-transition:enter="transition ease-out duration-300"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition ease-in duration-200"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="absolute inset-0 bg-black/50"
                    @click="showMobileCart = false"
                ></div>
                
                <!-- Cart Panel -->
                <div 
                    x-show="showMobileCart"
                    x-transition:enter="transition ease-out duration-300"
                    x-transition:enter-start="translate-x-full"
                    x-transition:enter-end="translate-x-0"
                    x-transition:leave="transition ease-in duration-200"
                    x-transition:leave-start="translate-x-0"
                    x-transition:leave-end="translate-x-full"
                    class="absolute right-0 top-0 bottom-0 w-full max-w-md bg-white dark:bg-gray-800 shadow-xl flex flex-col"
                >
                    <!-- Mobile Cart Header -->
                    <div class="p-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between safe-area-top">
                        <div class="flex items-center gap-2">
                            <h2 class="text-xl font-bold text-gray-900 dark:text-white">Current Sale</h2>
                            <button
                                @click="openCustomItemModal()"
                                class="px-2 py-1 bg-emerald-600 hover:bg-emerald-700 text-white text-xs rounded-lg transition touch-btn flex items-center gap-1"
                                title="Add Custom Item"
                            >
                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                </svg>
                                Custom
                            </button>
                        </div>
                        <button
                            @click="showMobileCart = false"
                            class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 touch-btn"
                        >
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    
                    <!-- Customer Selection (Mobile) -->
                    <div class="p-4 border-b border-gray-200 dark:border-gray-700">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Customer</label>
                        <div class="flex gap-2">
                            <select 
                                x-model="selectedCustomer"
                                class="flex-1 px-3 py-3 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base"
                            >
                                <option value="">Walk-in Customer</option>
                                <template x-for="customer in customers" :key="customer.id">
                                    <option :value="customer.id" x-text="customer.name"></option>
                                </template>
                            </select>
                            <button 
                                @click="showAddCustomerModal = true"
                                class="px-4 py-3 bg-green-600 hover:bg-green-700 text-white rounded-lg transition touch-btn"
                                title="Add New Customer"
                            >
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Mobile Cart Items -->
                    <div class="flex-1 overflow-y-auto scroll-smooth p-4">
                        <template x-if="cart.length === 0">
                            <div class="text-center py-12">
                                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                                </svg>
                                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Cart is empty</p>
                            </div>
                        </template>

                        <div class="space-y-3">
                            <template x-for="(item, index) in cart" :key="'mobile-' + index">
                                <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4 relative">
                                    <button 
                                        @click="removeFromCart(index)"
                                        class="absolute top-3 right-3 text-red-500 hover:text-red-700 touch-btn p-1"
                                    >
                                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                    <div class="flex items-center gap-2 mb-2 pr-8">
                                        <h4 class="font-medium text-gray-900 dark:text-white text-base" x-text="item.name"></h4>
                                        <span x-show="item.is_manual" class="px-1.5 py-0.5 bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 text-xs rounded font-medium">Custom</span>
                                    </div>
                                    <p class="text-sm text-gray-500 dark:text-gray-400 mb-3" x-text="'₱' + parseFloat(item.unit_price).toFixed(2) + ' per ' + item.unit"></p>
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-3">
                                            <button 
                                                @click="updateQuantity(index, item.unit === 'piece' ? -1 : -0.1)"
                                                class="w-10 h-10 flex items-center justify-center bg-white dark:bg-gray-600 rounded-lg border border-gray-300 dark:border-gray-500 touch-btn"
                                            >
                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4" />
                                                </svg>
                                            </button>
                                            <input
                                                type="number"
                                                :value="item.quantity.toFixed(item.unit === 'piece' ? 0 : 2)"
                                                @change="setQuantity(index, $event.target.value)"
                                                @focus="$event.target.select()"
                                                :step="item.unit === 'piece' ? 1 : 0.1"
                                                min="1"
                                                class="w-16 text-center font-medium dark:text-white text-lg bg-white dark:bg-gray-600 border border-gray-300 dark:border-gray-500 rounded-lg px-1 py-1 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                            >
                                            <button 
                                                @click="updateQuantity(index, item.unit === 'piece' ? 1 : 0.1)"
                                                class="w-10 h-10 flex items-center justify-center bg-white dark:bg-gray-600 rounded-lg border border-gray-300 dark:border-gray-500 touch-btn"
                                            >
                                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                                </svg>
                                            </button>
                                        </div>
                                        <div class="text-right">
                                            <span x-show="item.discount > 0" class="block text-xs text-gray-400 line-through" x-text="'₱' + (item.unit_price * item.quantity).toFixed(2)"></span>
                                            <span class="font-bold text-lg text-blue-600 dark:text-blue-400" x-text="'₱' + calculateItemPrice(item).toFixed(2)"></span>
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-end gap-2 mt-3">
                                        <label class="flex items-center gap-1 text-sm text-gray-500 dark:text-gray-400" title="Unchecked: discount is per piece (× quantity). Checked: discount is a flat total for this line.">
                                            <input
                                                type="checkbox"
                                                x-model="item.discountIsFlat"
                                                class="rounded border-gray-300 dark:border-gray-500 text-blue-600 focus:ring-blue-500"
                                            >
                                            flat total
                                        </label>
                                        <label class="text-sm text-gray-500 dark:text-gray-400">Discount</label>
                                        <span class="text-sm text-gray-500 dark:text-gray-400">₱</span>
                                        <input
                                            type="number"
                                            x-model.number="item.discount"
                                            @input="item.discount = Math.max(0, item.discount || 0)"
                                            step="0.01"
                                            min="0"
                                            placeholder="0.00"
                                            class="w-20 text-center dark:text-white bg-white dark:bg-gray-600 border border-gray-300 dark:border-gray-500 rounded-lg px-1 py-1 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                        >
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Mobile Cart Summary -->
                    <div class="border-t border-gray-200 dark:border-gray-700 p-4 space-y-3 safe-area-bottom">
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-600 dark:text-gray-400">Subtotal</span>
                            <span class="font-medium dark:text-white" x-text="'₱' + subtotal.toFixed(2)"></span>
                        </div>
                        <div class="flex justify-between text-sm" x-show="discountAmount > 0">
                            <span class="text-gray-600 dark:text-gray-400">Discount</span>
                            <span class="font-medium text-red-600 dark:text-red-400" x-text="'-₱' + discountAmount.toFixed(2)"></span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-600 dark:text-gray-400">Tax (0%)</span>
                            <span class="font-medium dark:text-white" x-text="'₱' + tax.toFixed(2)"></span>
                        </div>
                        <div class="flex justify-between text-xl font-bold border-t border-gray-200 dark:border-gray-700 pt-3">
                            <span class="dark:text-white">Total</span>
                            <span class="text-blue-600 dark:text-blue-400" x-text="'₱' + total.toFixed(2)"></span>
                        </div>

                        <!-- Mobile Action Buttons -->
                        <div class="space-y-3 pt-2">
                            <button 
                                @click="processPayment()"
                                :disabled="cart.length === 0 || isProcessing"
                                class="w-full bg-blue-600 hover:bg-blue-700 disabled:bg-gray-300 dark:disabled:bg-gray-600 text-white font-semibold py-4 rounded-xl transition touch-btn text-lg"
                            >
                                <span x-show="!isProcessing">Complete Sale</span>
                                <span x-show="isProcessing">Processing...</span>
                            </button>
                            <button 
                                @click="showQuotationModal = true; showMobileCart = false"
                                :disabled="cart.length === 0"
                                class="w-full bg-amber-500 hover:bg-amber-600 disabled:bg-gray-300 dark:disabled:bg-gray-600 text-white font-semibold py-4 rounded-xl transition touch-btn text-lg flex items-center justify-center gap-2"
                            >
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                Create Quotation
                            </button>
                            <button 
                                @click="clearCart()"
                                :disabled="cart.length === 0"
                                class="w-full bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 disabled:bg-gray-100 dark:disabled:bg-gray-800 text-gray-700 dark:text-gray-300 font-semibold py-3 rounded-xl transition touch-btn"
                            >
                                Clear Cart
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment Modal -->
    <div 
        x-show="showPaymentModal" 
        x-cloak
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showPaymentModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-md w-full mx-4">
            <div class="p-6">
                <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-4">Payment</h3>
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Delivery Fee</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400 font-medium">₱</span>
                            <input
                                type="number"
                                x-model.number="deliveryFee"
                                @input="calculateChange()"
                                step="0.01"
                                min="0"
                                placeholder="0.00"
                                class="w-full pl-7 pr-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                            >
                        </div>
                    </div>

                    <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-3 space-y-1.5">
                        <div class="flex justify-between text-sm text-gray-600 dark:text-gray-400">
                            <span>Items Total</span>
                            <span x-text="'₱' + subtotal.toFixed(2)"></span>
                        </div>
                        <div class="flex justify-between text-sm text-gray-600 dark:text-gray-400" x-show="discountAmount > 0">
                            <span>Discount</span>
                            <span class="text-red-600 dark:text-red-400" x-text="'-₱' + discountAmount.toFixed(2)"></span>
                        </div>
                        <div class="flex justify-between text-sm text-gray-600 dark:text-gray-400" x-show="deliveryFee > 0">
                            <span>Delivery Fee</span>
                            <span x-text="'₱' + deliveryFee.toFixed(2)"></span>
                        </div>
                        <div class="flex justify-between text-sm text-gray-600 dark:text-gray-400" x-show="surchargeAmount > 0">
                            <span>Surcharge (5%)</span>
                            <span x-text="'₱' + surchargeAmount.toFixed(2)"></span>
                        </div>
                        <div class="flex justify-between font-bold text-lg text-blue-600 dark:text-blue-400 border-t border-gray-200 dark:border-gray-600 pt-1.5">
                            <span>Grand Total</span>
                            <span x-text="'₱' + grandTotal.toFixed(2)"></span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Payment Method</label>
                        <select
                            x-model="paymentMethod"
                            @change="refreshCashReceived()"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                        >
                            <option value="cash">Cash</option>
                            <option value="cod">Cash on Delivery (COD)</option>
                            <option value="charge">Charge</option>
                            <option value="card">Card</option>
                            <option value="gcash">GCash</option>
                            <option value="paymaya">PayMaya</option>
                        </select>
                        <label class="mt-2 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300"
                               :class="paymentMethod === 'card' ? 'opacity-75 cursor-not-allowed' : 'cursor-pointer'">
                            <input
                                type="checkbox"
                                :checked="paymentMethod === 'card' || addSurcharge"
                                :disabled="paymentMethod === 'card'"
                                @change="addSurcharge = $event.target.checked; refreshCashReceived()"
                                class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                            >
                            <span>Add 5% surcharge</span>
                            <span x-show="paymentMethod === 'card'" class="text-xs text-gray-500 dark:text-gray-400">(automatic for card)</span>
                        </label>
                    </div>

                    <div x-show="paymentMethod === 'charge'" x-cloak>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Payment Terms</label>
                        <div class="grid grid-cols-4 gap-2">
                            <template x-for="days in [5, 10, 15, 30, 60]" :key="days">
                                <button
                                    type="button"
                                    @click="paymentTermDays = days"
                                    :class="paymentTermDays === days
                                        ? 'bg-blue-600 text-white border-blue-600'
                                        : 'bg-white dark:bg-gray-700 text-gray-700 dark:text-gray-300 border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-600'"
                                    class="px-3 py-2 border rounded-lg text-sm font-medium transition"
                                    x-text="days + ' Days'"
                                ></button>
                            </template>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">
                            Due date: <span class="font-medium" x-text="new Date(Date.now() + paymentTermDays * 86400000).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })"></span>
                        </p>

                        <div class="mt-4 pt-4 border-t border-gray-200 dark:border-gray-600">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Down Payment (Optional)</label>
                            <div class="relative">
                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400 font-medium">₱</span>
                                <input
                                    type="number"
                                    x-model.number="downPayment"
                                    @input="downPayment = Math.max(0, Math.min(downPayment || 0, grandTotal))"
                                    step="0.01"
                                    min="0"
                                    :max="grandTotal"
                                    placeholder="0.00"
                                    class="w-full pl-7 pr-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                                >
                            </div>
                            <div class="mt-2 flex justify-between text-sm">
                                <span class="text-gray-600 dark:text-gray-400">Balance Due</span>
                                <span class="font-bold text-gray-900 dark:text-white" x-text="'₱' + Math.max(0, grandTotal - downPayment).toFixed(2)"></span>
                            </div>

                            <div x-show="downPayment > 0" x-cloak class="mt-3">
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Down Payment Method</label>
                                <select
                                    x-model="downPaymentMethod"
                                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                                >
                                    <option value="cash">Cash</option>
                                    <option value="gcash">GCash</option>
                                    <option value="paymaya">PayMaya</option>
                                    <option value="card">Card</option>
                                    <option value="bank">Bank Transfer</option>
                                    <option value="check">Check</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div x-show="['card','gcash','paymaya'].includes(paymentMethod) || (paymentMethod === 'charge' && downPayment > 0 && ['card','gcash','paymaya','bank','check'].includes(downPaymentMethod))" x-cloak>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Reference Number</label>
                        <input
                            type="text"
                            x-model="referenceNumber"
                            placeholder="Enter reference / transaction number"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                        >
                    </div>

                    <div x-show="paymentMethod === 'cash'">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Cash Received</label>
                        <input
                            type="number"
                            x-model.number="cashReceived"
                            @input="calculateChange()"
                            step="0.01"
                            min="0"
                            placeholder="0.00"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                        >
                        <div class="mt-2 flex justify-between text-sm">
                            <span class="text-gray-600 dark:text-gray-400">Change</span>
                            <span class="font-bold" :class="change < 0 ? 'text-red-600' : 'text-green-600'" x-text="'₱' + Math.abs(change).toFixed(2)"></span>
                        </div>
                    </div>
                    <div x-show="paymentMethod === 'cod' && deliveryFee > 0" class="bg-blue-50 dark:bg-blue-900/20 rounded-lg px-3 py-2 text-sm text-blue-700 dark:text-blue-300">
                        COD total includes ₱<span x-text="deliveryFee.toFixed(2)"></span> delivery fee.
                    </div>
                </div>

                <div class="flex gap-3 mt-6">
                    <button 
                        @click="showPaymentModal = false"
                        class="flex-1 px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition"
                    >
                        Cancel
                    </button>
                    <button
                        @click="confirmPayment()"
                        :disabled="isProcessing || (paymentMethod === 'cash' && change < 0)"
                        class="flex-1 px-4 py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-gray-300 dark:disabled:bg-gray-600 text-white rounded-lg transition"
                    >
                        <span x-text="isProcessing ? 'Processing...' : 'Confirm Payment'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Weight Selector Modal -->
    <div 
        x-show="showWeightModal" 
        x-cloak
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showWeightModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-md w-full mx-4">
            <div class="p-6">
                <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-4">Select Quantity</h3>
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Product</label>
                        <div class="text-lg font-semibold text-gray-900 dark:text-white" x-text="pendingProduct?.name"></div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Quantity</label>
                        <div class="flex gap-2 mb-3">
                            <input 
                                type="number" 
                                x-model.number="weightValue"
                                @input="calculateWeightPrice()"
                                step="0.1"
                                min="0.1"
                                placeholder="Enter quantity"
                                class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                            >
                            <select 
                                x-model="weightUnit"
                                @change="calculateWeightPrice()"
                                class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                            >
                                <!-- Kilo conversions -->
                                <template x-if="pendingProduct?.unit === 'kilo'">
                                    <option value="gram">Grams</option>
                                </template>
                                <template x-if="pendingProduct?.unit === 'kilo'">
                                    <option value="kilo" selected>Kilos</option>
                                </template>
                                
                                <!-- Liter conversions -->
                                <template x-if="pendingProduct?.unit === 'liter'">
                                    <option value="milliliter">Milliliters</option>
                                </template>
                                <template x-if="pendingProduct?.unit === 'liter'">
                                    <option value="liter" selected>Liters</option>
                                </template>

                                <!-- Meter conversions -->
                                <template x-if="pendingProduct?.unit === 'meter'">
                                    <option value="foot">Feet</option>
                                </template>
                                <template x-if="pendingProduct?.unit === 'meter'">
                                    <option value="meter" selected>Meters</option>
                                </template>

                                <!-- Foot conversions -->
                                <template x-if="pendingProduct?.unit === 'foot'">
                                    <option value="foot" selected>Feet</option>
                                </template>
                                <template x-if="pendingProduct?.unit === 'foot'">
                                    <option value="meter">Meters</option>
                                </template>

                                <!-- No conversion options for package units -->
                                <template x-if="pendingProduct?.unit === 'bag' || pendingProduct?.unit === 'box' || pendingProduct?.unit === 'bundle' || pendingProduct?.unit === 'tube' || pendingProduct?.unit === 'knot' || pendingProduct?.unit === 'roll'">
                                    <option :value="pendingProduct?.unit" selected x-text="pendingProduct?.unit.charAt(0).toUpperCase() + pendingProduct?.unit.slice(1)"></option>
                                </template>

                                <!-- Cubic meter has no conversion -->
                                <template x-if="pendingProduct?.unit === 'cubic_meter'">
                                    <option value="cubic_meter" selected>Cubic Meters</option>
                                </template>

                                <!-- Additional sellable units configured for this product, each with its own price -->
                                <template x-for="u in (pendingProduct?.units || []).filter(u => u.unit !== pendingProduct?.unit)" :key="u.unit">
                                    <option :value="u.unit" x-text="u.label + ' (₱' + parseFloat(u.price).toFixed(2) + ' per ' + u.label + ')'"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                        <div class="flex justify-between text-sm mb-2">
                            <span class="text-gray-600 dark:text-gray-400">Unit Price</span>
                            <span
                                class="font-semibold dark:text-white"
                                x-text="(() => {
                                    const altUnit = (pendingProduct?.units || []).find(u => u.unit === weightUnit && u.unit !== pendingProduct?.unit);
                                    const price = altUnit ? altUnit.price : pendingProduct?.price;
                                    const label = altUnit ? altUnit.label : (pendingProduct?.unit === 'cubic_meter' ? 'cu.m' : pendingProduct?.unit);
                                    return '₱' + parseFloat(price).toFixed(2) + ' per ' + label;
                                })()"
                            ></span>
                        </div>
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-600 dark:text-gray-400">Total Price</span>
                            <span class="font-bold text-lg text-blue-600 dark:text-blue-400" x-text="'₱' + calculatedWeightPrice.toFixed(2)"></span>
                        </div>
                    </div>
                </div>

                <div class="flex gap-3 mt-6">
                    <button 
                        @click="showWeightModal = false; pendingProduct = null"
                        class="flex-1 px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition"
                    >
                        Cancel
                    </button>
                    <button 
                        @click="addPendingProductToCart()"
                        class="flex-1 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition"
                    >
                        Add to Cart
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success Modal -->
    <div
        x-show="showSuccessModal"
        x-cloak
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
    >
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-md w-full mx-4">
            <div class="p-6 text-center">
                <div class="w-16 h-16 bg-green-100 dark:bg-green-900 rounded-full flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8 text-green-600 dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-2">Sale Complete!</h3>
                <p class="text-gray-600 dark:text-gray-400 mb-4">The transaction was successful</p>
                <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4 mb-4">
                    <div class="text-sm text-gray-600 dark:text-gray-400">Total Paid</div>
                    <div class="text-2xl font-bold text-green-600 dark:text-green-400" x-text="'₱' + lastSaleTotal.toFixed(2)"></div>
                </div>

                <!-- Print Receipt Options -->
                <div class="space-y-2 mb-4">
                    <p class="text-sm font-medium text-gray-700 dark:text-gray-300">Print Receipt?</p>
                    <div class="flex gap-2">
                        <button
                            @click="printReceipt('delivery')"
                            class="flex-1 px-4 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition font-semibold flex items-center justify-center gap-2"
                        >
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            For Delivery
                        </button>
                        <button
                            @click="printReceipt('pickup')"
                            class="flex-1 px-4 py-3 bg-green-600 hover:bg-green-700 text-white rounded-lg transition font-semibold flex items-center justify-center gap-2"
                        >
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                            </svg>
                            For Pick Up
                        </button>
                    </div>
                </div>

                <button
                    @click="showSuccessModal = false"
                    class="w-full px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition"
                >
                    Skip & New Sale
                </button>
            </div>
        </div>
    </div>

    <!-- Add Customer Modal -->
    <div 
        x-show="showAddCustomerModal" 
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showAddCustomerModal = false"
    >
        <div 
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4"
        >
            <div class="p-6">
                <!-- Header -->
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-xl font-bold text-gray-900 dark:text-white">Add New Customer</h3>
                    <button 
                        @click="showAddCustomerModal = false"
                        class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 touch-btn rounded-lg"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Form -->
                <form @submit.prevent="saveCustomer()" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Name <span class="text-red-500">*</span></label>
                        <input 
                            type="text" 
                            x-model="newCustomer.name"
                            required
                            placeholder="Customer name"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Phone</label>
                        <input 
                            type="tel" 
                            x-model="newCustomer.phone"
                            placeholder="Phone number"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Email</label>
                        <input 
                            type="email" 
                            x-model="newCustomer.email"
                            placeholder="Email address"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Address</label>
                        <textarea 
                            x-model="newCustomer.address"
                            placeholder="Customer address"
                            rows="2"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base resize-none"
                        ></textarea>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Company</label>
                        <input 
                            type="text" 
                            x-model="newCustomer.company"
                            placeholder="Company name"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                    </div>

                    <!-- Error Message -->
                    <div x-show="customerError" class="bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-lg text-sm" x-text="customerError"></div>

                    <!-- Buttons -->
                    <div class="flex gap-3 pt-2">
                        <button 
                            type="button"
                            @click="showAddCustomerModal = false; resetCustomerForm()"
                            class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold touch-btn"
                        >
                            Cancel
                        </button>
                        <button 
                            type="submit"
                            :disabled="isSavingCustomer || !newCustomer.name"
                            class="flex-1 px-4 py-3 bg-green-600 hover:bg-green-700 disabled:bg-gray-300 dark:disabled:bg-gray-600 text-white rounded-xl transition font-semibold touch-btn"
                        >
                            <span x-show="!isSavingCustomer">Save Customer</span>
                            <span x-show="isSavingCustomer">Saving...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Out of Stock Modal -->
    <div 
        x-show="showOutOfStockModal" 
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showOutOfStockModal = false"
    >
        <div 
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-sm w-full mx-4 transform"
        >
            <div class="p-6">
                <!-- Icon -->
                <div class="flex items-center justify-center w-20 h-20 mx-auto mb-4 bg-red-100 dark:bg-red-900/30 rounded-full">
                    <svg class="w-10 h-10 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4M12 4v16m0-16L8 8m4-4l4 4" transform="rotate(45 12 12)" />
                    </svg>
                </div>

                <!-- Title -->
                <h3 class="text-xl font-bold text-gray-900 dark:text-white text-center mb-2" x-text="outOfStockTitle"></h3>
                
                <!-- Message -->
                <p class="text-gray-600 dark:text-gray-400 text-center mb-2" x-text="outOfStockMessage"></p>
                
                <!-- Product Info -->
                <div x-show="outOfStockProduct" class="bg-gray-50 dark:bg-gray-700 rounded-lg p-3 mb-6">
                    <p class="text-sm font-medium text-gray-900 dark:text-white text-center" x-text="outOfStockProduct"></p>
                </div>

                <!-- Button -->
                <button 
                    @click="showOutOfStockModal = false"
                    class="w-full px-4 py-3 bg-red-600 hover:bg-red-700 text-white rounded-xl transition font-semibold"
                >
                    Got it
                </button>
            </div>
        </div>
    </div>

    <!-- Clear Cart Confirmation Modal -->
    <div 
        x-show="showClearCartModal" 
        x-cloak
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showClearCartModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-md w-full mx-4 transform transition-all">
            <div class="p-6">
                <!-- Icon -->
                <div class="flex items-center justify-center w-16 h-16 mx-auto mb-4 bg-yellow-100 dark:bg-yellow-900/30 rounded-full">
                    <svg class="w-8 h-8 text-yellow-600 dark:text-yellow-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>

                <!-- Title -->
                <h3 class="text-xl font-bold text-gray-900 dark:text-white text-center mb-2">Clear Cart?</h3>
                
                <!-- Message -->
                <p class="text-gray-600 dark:text-gray-400 text-center mb-6">
                    Are you sure you want to clear the cart? This action cannot be undone!
                </p>

                <!-- Cart Summary -->
                <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4 mb-6">
                    <div class="flex justify-between items-center">
                        <span class="text-sm text-gray-600 dark:text-gray-400">Items in cart:</span>
                        <span class="font-semibold text-gray-900 dark:text-white" x-text="cart.length"></span>
                    </div>
                    <div class="flex justify-between items-center mt-2">
                        <span class="text-sm text-gray-600 dark:text-gray-400">Total amount:</span>
                        <span class="font-bold text-lg text-blue-600 dark:text-blue-400" x-text="'₱' + total.toFixed(2)"></span>
                    </div>
                </div>

                <!-- Buttons -->
                <div class="flex gap-3">
                    <button 
                        @click="showClearCartModal = false"
                        class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                    >
                        Cancel
                    </button>
                    <button 
                        @click="confirmClearCart()"
                        class="flex-1 px-4 py-3 bg-red-600 hover:bg-red-700 text-white rounded-lg transition font-semibold"
                    >
                        Clear Cart
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Quotation Modal -->
    <div 
        x-show="showQuotationModal" 
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showQuotationModal = false"
    >
        <div 
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-lg w-full mx-4 max-h-[90vh] overflow-y-auto"
        >
            <div class="p-6">
                <!-- Header -->
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-amber-100 dark:bg-amber-900/30 rounded-full flex items-center justify-center">
                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Create Quotation</h3>
                    </div>
                    <button 
                        @click="showQuotationModal = false"
                        class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 touch-btn rounded-lg"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Customer Info -->
                <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4 mb-4">
                    <div class="text-sm text-gray-600 dark:text-gray-400 mb-1">Customer</div>
                    <div class="font-semibold text-gray-900 dark:text-white" x-text="selectedCustomer ? customers.find(c => c.id == selectedCustomer)?.name : 'Walk-in Customer'"></div>
                </div>

                <!-- Items Summary -->
                <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4 mb-4">
                    <div class="text-sm text-gray-600 dark:text-gray-400 mb-2">Items (<span x-text="cart.length"></span>)</div>
                    <div class="max-h-40 overflow-y-auto space-y-2">
                        <template x-for="(item, index) in cart" :key="'quot-item-' + index">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-700 dark:text-gray-300">
                                    <span x-text="item.name + ' × ' + item.quantity.toFixed(item.unit === 'piece' ? 0 : 2)"></span>
                                    <span x-show="item.is_manual" class="ml-1 px-1 py-0.5 bg-emerald-100 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 text-xs rounded">Custom</span>
                                </span>
                                <span class="font-medium text-gray-900 dark:text-white" x-text="'₱' + calculateItemPrice(item).toFixed(2)"></span>
                            </div>
                        </template>
                    </div>
                    <div class="border-t border-gray-200 dark:border-gray-600 mt-3 pt-3">
                        <div class="flex justify-between">
                            <span class="font-semibold text-gray-900 dark:text-white">Total</span>
                            <span class="font-bold text-lg text-amber-600 dark:text-amber-400" x-text="'₱' + total.toFixed(2)"></span>
                        </div>
                    </div>
                </div>

                <!-- Quotation Options -->
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Valid For (Days)</label>
                        <select 
                            x-model="quotationValidDays"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                            <option value="7">7 Days</option>
                            <option value="15">15 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Down Payment (Optional)</label>
                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400 font-medium">₱</span>
                            <input
                                type="number"
                                x-model.number="quotationDownPayment"
                                @input="quotationDownPayment = Math.max(0, Math.min(quotationDownPayment || 0, total))"
                                step="0.01"
                                min="0"
                                :max="total"
                                placeholder="0.00"
                                class="w-full pl-8 pr-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-base"
                            >
                        </div>
                        <div x-show="quotationDownPayment > 0" x-cloak class="mt-2 flex justify-between text-sm">
                            <span class="text-gray-600 dark:text-gray-400">Balance Due</span>
                            <span class="font-bold text-gray-900 dark:text-white" x-text="'₱' + Math.max(0, total - quotationDownPayment).toFixed(2)"></span>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Notes (Optional)</label>
                        <textarea
                            x-model="quotationNotes"
                            placeholder="Add any notes or terms for this quotation..."
                            rows="3"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-base resize-none"
                        ></textarea>
                    </div>
                </div>

                <!-- Error Message -->
                <div x-show="quotationError" class="bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-lg text-sm mt-4" x-text="quotationError"></div>

                <!-- Buttons -->
                <div class="flex gap-3 mt-6">
                    <button 
                        @click="showQuotationModal = false"
                        class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold touch-btn"
                    >
                        Cancel
                    </button>
                    <button 
                        @click="createQuotation()"
                        :disabled="isCreatingQuotation || cart.length === 0"
                        class="flex-1 px-4 py-3 bg-amber-500 hover:bg-amber-600 disabled:bg-gray-300 dark:disabled:bg-gray-600 text-white rounded-xl transition font-semibold touch-btn flex items-center justify-center gap-2"
                    >
                        <span x-show="!isCreatingQuotation">Create & Print</span>
                        <span x-show="isCreatingQuotation">Creating...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Quotation Success Modal -->
    <div
        x-show="showQuotationSuccessModal"
        x-cloak
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4">
            <div class="p-6 text-center">
                <div class="w-16 h-16 bg-amber-100 dark:bg-amber-900/30 rounded-full flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-2">Quotation Created!</h3>
                <p class="text-gray-600 dark:text-gray-400 mb-2">Your quotation has been saved successfully</p>
                <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4 mb-4">
                    <div class="text-sm text-gray-600 dark:text-gray-400">Quotation Number</div>
                    <div class="text-lg font-bold text-amber-600 dark:text-amber-400" x-text="lastQuotationNumber"></div>
                </div>
                <div class="flex gap-3">
                    <button
                        @click="printQuotation()"
                        class="flex-1 px-4 py-3 bg-amber-500 hover:bg-amber-600 text-white rounded-xl transition font-semibold flex items-center justify-center gap-2"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        Print
                    </button>
                    <button
                        @click="showQuotationSuccessModal = false"
                        class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Custom Item Modal -->
    <div
        x-show="showCustomItemModal"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showCustomItemModal = false"
        @keydown.escape.window="showCustomItemModal = false"
    >
        <div
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-lg w-full mx-4 max-h-[90vh] overflow-y-auto"
        >
            <div class="p-6">
                <!-- Header -->
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-emerald-100 dark:bg-emerald-900/30 rounded-full flex items-center justify-center">
                            <svg class="w-5 h-5 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Add Custom Item</h3>
                    </div>
                    <button
                        @click="showCustomItemModal = false"
                        class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 touch-btn rounded-lg"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Add an item that is not in the product inventory. This is only available for quotations.</p>

                <!-- Form Fields -->
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Item Description *</label>
                        <input
                            type="text"
                            x-model="customItem.name"
                            placeholder="Enter item name or description"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-emerald-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Quantity *</label>
                            <input
                                type="number"
                                x-model="customItem.quantity"
                                @input="calculateCustomItemPrice()"
                                min="0.01"
                                step="0.01"
                                placeholder="1"
                                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-emerald-500 dark:bg-gray-700 dark:text-white text-base"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Unit *</label>
                            <select
                                x-model="customItem.unit"
                                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-emerald-500 dark:bg-gray-700 dark:text-white text-base"
                            >
                                <option value="piece">Piece</option>
                                <option value="liter">Liter</option>
                                <option value="milliliter">Milliliter</option>
                                <option value="kilo">Kilo</option>
                                <option value="gram">Gram</option>
                                <option value="foot">Foot</option>
                                <option value="meter">Meter</option>
                                <option value="cubic_meter">Cubic Meter</option>
                                <option value="bag">Bag</option>
                                <option value="knot">Knot</option>
                                <option value="bundle">Bundle</option>
                                <option value="box">Box</option>
                                <option value="tube">Tube</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Unit Price (₱) *</label>
                        <input
                            type="number"
                            x-model="customItem.unit_price"
                            @input="calculateCustomItemPrice()"
                            min="0"
                            step="0.01"
                            placeholder="0.00"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-emerald-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                    </div>

                    <!-- Calculated Total -->
                    <div class="bg-gray-50 dark:bg-gray-700 rounded-lg p-4">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600 dark:text-gray-400">Line Total</span>
                            <span class="text-xl font-bold text-emerald-600 dark:text-emerald-400" x-text="'₱' + customItem.total.toFixed(2)"></span>
                        </div>
                    </div>
                </div>

                <!-- Error Message -->
                <div x-show="customItemError" class="bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-lg text-sm mt-4" x-text="customItemError"></div>

                <!-- Buttons -->
                <div class="flex gap-3 mt-6">
                    <button
                        @click="showCustomItemModal = false"
                        class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold touch-btn"
                    >
                        Cancel
                    </button>
                    <button
                        @click="addCustomItemToCart()"
                        class="flex-1 px-4 py-3 bg-emerald-500 hover:bg-emerald-600 text-white rounded-xl transition font-semibold touch-btn flex items-center justify-center gap-2"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        Add to Cart
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Reprint Modal -->
    <div
        x-show="showReprintModal"
        x-cloak
        @keydown.escape.window="showReprintModal = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showReprintModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-2xl w-full mx-4 max-h-[85vh] overflow-hidden flex flex-col">
            <!-- Header -->
            <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-purple-100 dark:bg-purple-900/30 rounded-full flex items-center justify-center">
                            <svg class="w-5 h-5 text-purple-600 dark:text-purple-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Reprint Receipt</h3>
                    </div>
                    <button
                        @click="showReprintModal = false"
                        class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 touch-btn rounded-lg"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Search -->
                <div class="mt-4">
                    <input
                        type="text"
                        x-model="reprintSearchQuery"
                        @input="searchRecentSales()"
                        placeholder="Search by receipt # or customer name..."
                        class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-purple-500 dark:bg-gray-700 dark:text-white text-base"
                    >
                </div>

                <!-- Date Range (defaults to no range — search across all dates) -->
                <div class="mt-3 flex items-center gap-2">
                    <input
                        type="date"
                        x-model="reprintDateFrom"
                        @change="searchRecentSales()"
                        class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm dark:bg-gray-700 dark:text-white"
                    >
                    <span class="text-gray-400 text-sm">to</span>
                    <input
                        type="date"
                        x-model="reprintDateTo"
                        @change="searchRecentSales()"
                        class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm dark:bg-gray-700 dark:text-white"
                    >
                    <button
                        x-show="reprintDateFrom || reprintDateTo"
                        @click="reprintDateFrom = ''; reprintDateTo = ''; searchRecentSales()"
                        class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                    >Clear</button>
                </div>
            </div>

            <!-- Sales List -->
            <div class="flex-1 overflow-y-auto p-6">
                <div x-show="isLoadingRecentSales" class="text-center py-8">
                    <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-purple-600"></div>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Loading recent sales...</p>
                </div>

                <div x-show="!isLoadingRecentSales && filteredRecentSales.length === 0" class="text-center py-8">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">No recent sales found</p>
                </div>

                <div class="space-y-3">
                    <template x-for="sale in filteredRecentSales" :key="sale.id">
                        <div
                            class="rounded-lg p-4 transition border"
                            :class="sale.is_voided
                                ? 'bg-red-50 dark:bg-red-900/20 border-red-300 dark:border-red-700 opacity-75'
                                : 'bg-gray-50 dark:bg-gray-700 hover:bg-gray-100 dark:hover:bg-gray-600 cursor-pointer border-transparent hover:border-purple-500'"
                            @click="!sale.is_voided && (selectedSaleForReprint = sale, showReprintTypeModal = true)"
                        >
                            <div class="flex items-start justify-between">
                                <div class="flex-1">
                                    <div class="flex items-center gap-2 mb-1 flex-wrap">
                                        <span class="font-semibold text-gray-900 dark:text-white" x-text="'Receipt #' + String(sale.id).padStart(6, '0')"></span>
                                        <span class="text-xs px-2 py-1 bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 rounded">Sale</span>
                                        <span x-show="sale.is_voided" class="text-xs px-2 py-1 bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-400 rounded font-semibold">VOIDED</span>
                                    </div>
                                    <div class="text-sm text-gray-600 dark:text-gray-400 mb-1">
                                        <span class="font-medium">Customer:</span>
                                        <span x-text="sale.customer ? sale.customer.name : 'Walk-in Customer'"></span>
                                    </div>
                                    <div class="text-sm text-gray-600 dark:text-gray-400 mb-1">
                                        <span class="font-medium">Date:</span>
                                        <span x-text="new Date(sale.date).toLocaleString('en-US', {month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit'})"></span>
                                    </div>
                                    <div class="text-sm text-gray-600 dark:text-gray-400">
                                        <span class="font-medium">Items:</span>
                                        <span x-text="sale.sale_items_count + ' item(s)'"></span>
                                    </div>
                                    <div x-show="sale.is_voided" class="text-xs text-red-600 dark:text-red-400 mt-1">
                                        <span class="font-medium">Void reason:</span>
                                        <span x-text="sale.void_reason"></span>
                                    </div>

                                    <!-- Per-item list: exchange works on a sale from any date, but per-item
                                         void stays limited to the current open session below -->
                                    <div
                                        x-show="!sale.is_voided && (sale.sale_items || []).length"
                                        class="mt-2 space-y-0.5"
                                    >
                                        <template x-for="item in (sale.sale_items || [])" :key="item.id">
                                            <div
                                                x-show="!item.is_voided"
                                                class="flex items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400 pl-2 border-l-2 border-gray-200 dark:border-gray-600"
                                            >
                                                <span
                                                    class="truncate"
                                                    x-text="(item.is_manual ? item.product_description : (item.product ? item.product.name : item.product_description)) + ' × ' + parseFloat(item.quantity)"
                                                ></span>
                                                <div class="shrink-0 flex items-center gap-1.5">
                                                    <button
                                                        @click.stop="openExchangeItemModal(sale, item)"
                                                        class="text-blue-500 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
                                                        title="Exchange this item for another product"
                                                    >
                                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4" />
                                                        </svg>
                                                    </button>
                                                    <button
                                                        x-show="registerSessionId && sale.cash_register_session_id == registerSessionId && sale.sale_items.filter(i => !i.is_voided).length > 1"
                                                        @click.stop="openVoidItemModal(sale, item)"
                                                        class="text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300"
                                                        title="Void this item"
                                                    >
                                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                        </svg>
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                    </div>

                                    <!-- Payments logged after the sale (Settle Invoice). Only ones taken in
                                         the current open session can be voided, same as sale voids. -->
                                    <div
                                        x-show="!sale.is_voided && (sale.payments || []).length"
                                        class="mt-2 space-y-0.5"
                                    >
                                        <div class="text-xs font-medium text-gray-600 dark:text-gray-300">Payments:</div>
                                        <template x-for="payment in (sale.payments || [])" :key="payment.id">
                                            <div class="flex items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400 pl-2 border-l-2 border-gray-200 dark:border-gray-600">
                                                <span class="truncate"
                                                      x-text="new Date(payment.created_at).toLocaleString('en-US', {month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit'})
                                                          + ' · ' + payment.payment_method.toUpperCase()
                                                          + ' · ₱' + parseFloat(payment.amount).toFixed(2)
                                                          + (parseFloat(payment.withholding_amount) > 0 ? ' (+₱' + parseFloat(payment.withholding_amount).toFixed(2) + ' withheld)' : '')"></span>
                                                <button
                                                    x-show="registerSessionId && payment.cash_register_session_id == registerSessionId"
                                                    @click.stop="openVoidPaymentModal(sale, payment)"
                                                    class="shrink-0 text-red-500 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300"
                                                    title="Void this payment"
                                                >
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                                <div class="text-right flex flex-col items-end gap-2">
                                    <div class="text-lg font-bold"
                                         :class="sale.is_voided ? 'text-red-400 line-through' : 'text-purple-600 dark:text-purple-400'"
                                         x-text="'₱' + parseFloat(sale.total).toFixed(2)"></div>
                                    <!-- Whole-sale void: any date. A past sale's refund comes out of the
                                         current drawer; the server refuses one still in another cashier's open session. -->
                                    <button
                                        x-show="!sale.is_voided && registerSessionId"
                                        @click.stop="openVoidModal(sale)"
                                        class="text-xs px-3 py-1 bg-red-100 hover:bg-red-200 dark:bg-red-900/30 dark:hover:bg-red-900/50 text-red-700 dark:text-red-400 rounded-lg transition font-semibold"
                                    >
                                        Void
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Footer -->
            <div class="p-6 border-t border-gray-200 dark:border-gray-700">
                <button
                    @click="showReprintModal = false"
                    class="w-full px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                >
                    Cancel
                </button>
            </div>
        </div>
    </div>

    <!-- Reprint Type Selection Modal -->
    <div
        x-show="showReprintTypeModal"
        x-cloak
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-[60]"
        @click.self="showReprintTypeModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-md w-full mx-4">
            <div class="p-6 text-center">
                <div class="w-16 h-16 bg-purple-100 dark:bg-purple-900/30 rounded-full flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8 text-purple-600 dark:text-purple-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-2">Select Receipt Type</h3>
                <p class="text-gray-600 dark:text-gray-400 mb-4">
                    Receipt <span x-text="selectedSaleForReprint ? '#' + String(selectedSaleForReprint.id).padStart(6, '0') : ''"></span>
                </p>

                <!-- Receipt Type Options -->
                <div class="space-y-2 mb-4">
                    <button
                        @click="reprintReceipt('delivery')"
                        class="w-full px-4 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition font-semibold flex items-center justify-center gap-2"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                        Print For Delivery
                    </button>
                    <button
                        @click="reprintReceipt('pickup')"
                        class="w-full px-4 py-3 bg-green-600 hover:bg-green-700 text-white rounded-lg transition font-semibold flex items-center justify-center gap-2"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" />
                        </svg>
                        Print For Pick Up
                    </button>
                </div>

                <button
                    @click="showReprintTypeModal = false"
                    class="w-full px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition"
                >
                    Cancel
                </button>
            </div>
        </div>
    </div>

    <!-- Void Transaction Modal -->
    <div
        x-show="showVoidModal"
        x-cloak
        @keydown.escape.window="showVoidModal = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showVoidModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4">
            <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-3">
                    <div class="p-2 bg-red-100 dark:bg-red-900/30 rounded-lg">
                        <svg class="w-6 h-6 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Void Transaction</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400" x-text="saleToVoid ? 'Receipt #' + String(saleToVoid.id).padStart(6, '0') + ' — ₱' + parseFloat(saleToVoid.total).toFixed(2) : ''"></p>
                    </div>
                </div>
            </div>
            <div class="p-6 space-y-4">
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    This will permanently void the sale and restore inventory. This action cannot be undone.
                </p>
                <p x-show="saleToVoid && saleToVoid.cash_register_session_id != registerSessionId"
                   class="text-sm p-3 rounded-lg bg-amber-50 dark:bg-amber-900/20 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-700"
                   x-text="saleToVoid
                       ? 'This sale is from a past register session (' + new Date(saleToVoid.date).toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'}) + ').'
                         + (parseFloat(saleToVoid.amount_paid) > 0
                             ? ' Any refund of the ₱' + parseFloat(saleToVoid.amount_paid).toFixed(2) + ' paid comes out of your current drawer, unless the manager deducts it from the customer\'s unpaid balance.'
                             : '')
                       : ''"></p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reason for void <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        x-model="voidReason"
                        placeholder="e.g. Wrong item, customer cancelled..."
                        class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-red-500 dark:bg-gray-700 dark:text-white text-base"
                        @keydown.enter="submitVoidRequest()"
                    >
                </div>
            </div>
            <div class="p-6 border-t border-gray-200 dark:border-gray-700 flex gap-3">
                <button
                    @click="showVoidModal = false; voidReason = ''; saleToVoid = null"
                    class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                >
                    Cancel
                </button>
                <button
                    @click="submitVoidRequest()"
                    :disabled="!voidReason.trim() || isVoiding"
                    class="flex-1 px-4 py-3 bg-red-600 hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-xl transition font-semibold flex items-center justify-center gap-2"
                >
                    <svg x-show="isVoiding" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                    </svg>
                    <span x-text="isVoiding ? 'Submitting...' : 'Request Void'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Void Payment Modal (undo one Settle Invoice payment; the sale stays) -->
    <div
        x-show="showVoidPaymentModal"
        x-cloak
        @keydown.escape.window="showVoidPaymentModal = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showVoidPaymentModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4">
            <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-3">
                    <div class="p-2 bg-red-100 dark:bg-red-900/30 rounded-lg">
                        <svg class="w-6 h-6 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Void Payment</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400"
                           x-text="paymentToVoid ? 'Receipt #' + String(paymentToVoid.sale_id).padStart(6, '0') + ' — ₱' + parseFloat(paymentToVoid.amount).toFixed(2) + ' ' + paymentToVoid.payment_method.toUpperCase() : ''"></p>
                    </div>
                </div>
            </div>
            <div class="p-6 space-y-4">
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    This will cancel this payment only. The amount goes back on the customer's balance and comes off this register session. The sale and its items stay. This action cannot be undone.
                </p>
                <p x-show="paymentToVoid && parseFloat(paymentToVoid.withholding) > 0" class="text-sm text-orange-700 dark:text-orange-400"
                   x-text="paymentToVoid ? 'The ₱' + parseFloat(paymentToVoid.withholding).toFixed(2) + ' tax withheld on this payment is voided too.' : ''"></p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reason for void <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        x-model="voidReason"
                        placeholder="e.g. Wrong invoice, wrong amount, wrong payment method..."
                        class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-red-500 dark:bg-gray-700 dark:text-white text-base"
                        @keydown.enter="submitPaymentVoidRequest()"
                    >
                </div>
            </div>
            <div class="p-6 border-t border-gray-200 dark:border-gray-700 flex gap-3">
                <button
                    @click="showVoidPaymentModal = false; voidReason = ''; paymentToVoid = null"
                    class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                >
                    Cancel
                </button>
                <button
                    @click="submitPaymentVoidRequest()"
                    :disabled="!voidReason.trim() || isVoiding"
                    class="flex-1 px-4 py-3 bg-red-600 hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-xl transition font-semibold flex items-center justify-center gap-2"
                >
                    <svg x-show="isVoiding" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                    </svg>
                    <span x-text="isVoiding ? 'Submitting...' : 'Request Void'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Void Item Modal (void a single line item from a completed sale) -->
    <div
        x-show="showVoidItemModal"
        x-cloak
        @keydown.escape.window="showVoidItemModal = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showVoidItemModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4">
            <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-3">
                    <div class="p-2 bg-red-100 dark:bg-red-900/30 rounded-lg">
                        <svg class="w-6 h-6 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Void Item</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400" x-text="itemToVoid ? itemToVoid.name + ' — ₱' + parseFloat(itemToVoid.price).toFixed(2) : ''"></p>
                    </div>
                </div>
            </div>
            <div class="p-6 space-y-4">
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    This will remove just this item from the sale, restore its stock, and refund/adjust the amount already collected for it. The rest of the sale is unaffected. This action cannot be undone.
                </p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reason for void <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        x-model="voidReason"
                        placeholder="e.g. Wrong item, customer returned this one..."
                        class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-red-500 dark:bg-gray-700 dark:text-white text-base"
                        @keydown.enter="submitItemVoidRequest()"
                    >
                </div>
            </div>
            <div class="p-6 border-t border-gray-200 dark:border-gray-700 flex gap-3">
                <button
                    @click="showVoidItemModal = false; voidReason = ''; itemToVoid = null"
                    class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                >
                    Cancel
                </button>
                <button
                    @click="submitItemVoidRequest()"
                    :disabled="!voidReason.trim() || isVoiding"
                    class="flex-1 px-4 py-3 bg-red-600 hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-xl transition font-semibold flex items-center justify-center gap-2"
                >
                    <svg x-show="isVoiding" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                    </svg>
                    <span x-text="isVoiding ? 'Submitting...' : 'Request Void'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Exchange Item Modal (swap a single line item of a completed sale) -->
    <div
        x-show="showExchangeItemModal"
        x-cloak
        @keydown.escape.window="showExchangeItemModal = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showExchangeItemModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-2xl w-full mx-4 max-h-[90vh] flex flex-col">
            <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center gap-3">
                    <div class="p-2 bg-blue-100 dark:bg-blue-900/30 rounded-lg">
                        <svg class="w-6 h-6 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Exchange Item</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400" x-text="itemToExchange ? 'Replacing: ' + itemToExchange.name + ' × ' + parseFloat(itemToExchange.quantity) + ' — ₱' + parseFloat(itemToExchange.price).toFixed(2) : ''"></p>
                    </div>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto p-6 space-y-4">
                <!-- Replacement lines already added to this exchange -->
                <div x-show="exchangeItems.length > 0" class="space-y-2">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Replacing with</label>
                    <template x-for="(line, index) in exchangeItems" :key="index">
                        <div class="flex items-center justify-between gap-3 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-xl">
                            <div class="min-w-0">
                                <p class="font-medium text-gray-900 dark:text-white truncate" x-text="line.product_name"></p>
                                <p class="text-xs text-gray-500 dark:text-gray-400" x-text="parseFloat(line.quantity) + ' ' + line.unit + ' × ₱' + parseFloat(line.unit_price).toFixed(2) + ' = ₱' + exchangeLineTotal(line).toFixed(2)"></p>
                            </div>
                            <button @click="removeExchangeLine(index)" class="text-sm text-red-600 dark:text-red-400 hover:underline shrink-0">Remove</button>
                        </div>
                    </template>
                </div>

                <!-- Pick a replacement product to add -->
                <div x-show="!exchangeProduct">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                        <span x-text="exchangeItems.length > 0 ? 'Add another replacement product' : 'Replacement product'"></span>
                        <span class="text-red-500">*</span>
                    </label>
                    <input
                        type="text"
                        x-model="exchangeSearchQuery"
                        placeholder="Search product..."
                        class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base mb-3"
                    >
                    <div class="max-h-64 overflow-y-auto space-y-1 border border-gray-200 dark:border-gray-700 rounded-xl p-2">
                        <template x-for="product in exchangeProductResults()" :key="product.id">
                            <button
                                @click="selectExchangeProduct(product)"
                                class="w-full text-left px-3 py-2 rounded-lg hover:bg-blue-50 dark:hover:bg-blue-900/20 transition flex items-center justify-between gap-3"
                            >
                                <span class="text-sm text-gray-800 dark:text-gray-200 truncate" x-text="product.name"></span>
                                <span class="text-xs shrink-0 text-gray-500 dark:text-gray-400">
                                    <span x-text="'₱' + parseFloat(product.price).toFixed(2)"></span>
                                    <span x-text="' · stock ' + parseFloat(product.inventory?.quantity || 0)"></span>
                                </span>
                            </button>
                        </template>
                        <p x-show="exchangeProductResults().length === 0" class="text-sm text-gray-500 dark:text-gray-400 text-center py-4">No products found.</p>
                    </div>
                </div>

                <!-- Quantity / unit / price for the product just picked, then add it as a line -->
                <div x-show="exchangeProduct" class="space-y-4">
                    <div class="flex items-center justify-between gap-3 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-xl">
                        <div>
                            <p class="font-semibold text-gray-900 dark:text-white" x-text="exchangeProduct?.name"></p>
                            <p class="text-xs text-gray-500 dark:text-gray-400" x-text="'Available stock: ' + parseFloat(exchangeProduct?.inventory?.quantity || 0)"></p>
                        </div>
                        <button @click="exchangeProduct = null" class="text-sm text-blue-600 dark:text-blue-400 hover:underline shrink-0">Change</button>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Quantity</label>
                            <input
                                type="number" min="0.01" step="0.01"
                                x-model.number="exchangeQuantity"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                            >
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Unit</label>
                            <select
                                x-model="exchangeUnit"
                                @change="applyExchangeUnitPrice()"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                            >
                                <template x-for="u in (exchangeProduct?.units || [])" :key="u.unit">
                                    <option :value="u.unit" x-text="u.label"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Unit price</label>
                            <input
                                type="number" min="0" step="0.01"
                                x-model.number="exchangeUnitPrice"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white"
                            >
                        </div>
                    </div>

                    <button
                        @click="addExchangeLine()"
                        :disabled="!(exchangeQuantity > 0)"
                        class="w-full px-4 py-2 bg-blue-100 dark:bg-blue-900/40 text-blue-700 dark:text-blue-300 rounded-xl hover:bg-blue-200 dark:hover:bg-blue-900/60 disabled:opacity-50 transition font-semibold text-sm"
                    >
                        + Add to exchange
                    </button>
                </div>

                <!-- What the swap does to the money -->
                <div x-show="exchangeItems.length > 0" class="p-4 bg-gray-50 dark:bg-gray-700/50 rounded-xl space-y-1 text-sm">
                    <div class="flex justify-between text-gray-600 dark:text-gray-400">
                        <span>Item removed</span>
                        <span x-text="'−₱' + parseFloat(itemToExchange?.price || 0).toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between text-gray-600 dark:text-gray-400">
                        <span>Items added</span>
                        <span x-text="'+₱' + exchangeItemsTotal().toFixed(2)"></span>
                    </div>
                    <div class="flex justify-between font-bold pt-1 border-t border-gray-200 dark:border-gray-600"
                         :class="exchangeDifference() > 0 ? 'text-green-600 dark:text-green-400' : (exchangeDifference() < 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white')">
                        <span x-text="exchangeDifference() > 0 ? 'Customer pays' : (exchangeDifference() < 0 ? 'Refund customer' : 'No difference')"></span>
                        <span x-text="'₱' + Math.abs(exchangeDifference()).toFixed(2)"></span>
                    </div>
                </div>

                <div x-show="exchangeItems.length > 0">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reason for exchange <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        x-model="exchangeReason"
                        placeholder="e.g. Customer wanted a different size..."
                        class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-blue-500 dark:bg-gray-700 dark:text-white text-base"
                        @keydown.enter="submitItemExchangeRequest()"
                    >
                </div>
            </div>

            <div class="p-6 border-t border-gray-200 dark:border-gray-700 flex gap-3">
                <button
                    @click="closeExchangeItemModal()"
                    class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                >
                    Cancel
                </button>
                <button
                    @click="submitItemExchangeRequest()"
                    :disabled="exchangeItems.length === 0 || !exchangeReason.trim() || isExchanging"
                    class="flex-1 px-4 py-3 bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-xl transition font-semibold flex items-center justify-center gap-2"
                >
                    <svg x-show="isExchanging" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                    </svg>
                    <span x-text="isExchanging ? 'Submitting...' : 'Request Exchange'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Void Waiting Modal (cashier polls for approval) -->
    <div
        x-show="showVoidWaitingModal"
        x-cloak
        class="fixed inset-0 bg-black/60 flex items-center justify-center z-50"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-sm w-full mx-4 p-8 text-center">
            <div class="mb-4 flex justify-center">
                <div class="p-4 bg-yellow-100 dark:bg-yellow-900/30 rounded-full">
                    <svg class="w-10 h-10 text-yellow-600 dark:text-yellow-400 animate-pulse" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-2">Waiting for Approval</h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-1"
               x-text="(voidPollTarget === 'exchange' ? 'Your exchange request' : 'Your void request') + ' has been sent to the manager.'"></p>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-6">Please wait while they review it...</p>
            <div class="flex gap-3 justify-center">
                <div class="animate-spin rounded-full h-5 w-5 border-b-2 border-yellow-500"></div>
            </div>
            <button
                @click="cancelVoidRequest()"
                class="mt-6 w-full px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition text-sm font-medium"
            >
                Cancel Request
            </button>
        </div>
    </div>

    <!-- Void Rejected Modal -->
    <div
        x-show="showVoidRejectedModal"
        x-cloak
        @keydown.escape.window="showVoidRejectedModal = false"
        class="fixed inset-0 bg-black/60 flex items-center justify-center z-50"
        @click.self="showVoidRejectedModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-sm w-full mx-4 p-8 text-center">
            <div class="mb-4 flex justify-center">
                <div class="p-4 bg-red-100 dark:bg-red-900/30 rounded-full">
                    <svg class="w-10 h-10 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-2">Void Rejected</h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-1">The manager has rejected this void request.</p>
            <p class="text-sm font-medium text-red-600 dark:text-red-400 mb-6" x-text="'Reason: ' + voidRejectionReason"></p>
            <button
                @click="showVoidRejectedModal = false"
                class="w-full px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
            >
                OK
            </button>
        </div>
    </div>

    <!-- Settle Outstanding Invoice Modal -->
    <div
        x-show="showSettleModal"
        x-cloak
        @keydown.escape.window="showSettleModal = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showSettleModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-2xl w-full mx-4 max-h-[85vh] overflow-hidden flex flex-col">
            <!-- Header -->
            <div class="p-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-teal-100 dark:bg-teal-900/30 rounded-full flex items-center justify-center">
                            <svg class="w-5 h-5 text-teal-600 dark:text-teal-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 3H5a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2V5a2 2 0 00-2-2z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Settle Outstanding Invoice</h3>
                    </div>
                    <button
                        @click="showSettleModal = false"
                        class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 touch-btn rounded-lg"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Customer Picker -->
                <div class="mt-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Customer</label>
                    <select
                        x-model="settleCustomerId"
                        @change="fetchOutstandingInvoices()"
                        class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-teal-500 dark:bg-gray-700 dark:text-white text-base"
                    >
                        <option value="">Select a customer...</option>
                        <template x-for="customer in customers" :key="customer.id">
                            <option :value="customer.id" x-text="customer.name"></option>
                        </template>
                    </select>
                </div>
            </div>

            <!-- Invoice List -->
            <div class="flex-1 overflow-y-auto p-6">
                <div x-show="isLoadingOutstanding" class="text-center py-8">
                    <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-teal-600"></div>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Loading outstanding invoices...</p>
                </div>

                <div x-show="!isLoadingOutstanding && settleCustomerId && settleOutstandingInvoices.length === 0" class="text-center py-8">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">This customer has no outstanding invoices.</p>
                </div>

                <div x-show="!settleCustomerId" class="text-center py-8 text-sm text-gray-500 dark:text-gray-400">
                    Select a customer to view their outstanding invoices.
                </div>

                <div class="space-y-3">
                    <template x-for="invoice in settleOutstandingInvoices" :key="invoice.id">
                        <div
                            class="rounded-lg p-4 border transition cursor-pointer"
                            :class="selectedSettleInvoices[invoice.id]
                                ? 'bg-teal-50 dark:bg-teal-900/20 border-teal-500'
                                : 'bg-gray-50 dark:bg-gray-700 border-transparent hover:border-teal-300'"
                            @click="toggleSettleInvoice(invoice)"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-start gap-3 flex-1">
                                    <input
                                        type="checkbox"
                                        :checked="!!selectedSettleInvoices[invoice.id]"
                                        @click.stop="toggleSettleInvoice(invoice)"
                                        class="mt-1 w-4 h-4 text-teal-600 rounded focus:ring-teal-500"
                                    >
                                    <div class="flex-1">
                                        <div class="flex items-center gap-2 flex-wrap mb-1">
                                            <span class="font-semibold text-gray-900 dark:text-white" x-text="invoice.invoice_number"></span>
                                            <span class="text-xs px-2 py-0.5 rounded-full font-medium" :class="agingBadgeClass(invoice.aging_bucket)" x-text="invoice.aging_bucket"></span>
                                        </div>
                                        <div class="text-sm text-gray-600 dark:text-gray-400">
                                            Due: <span x-text="invoice.due_date ? new Date(invoice.due_date).toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'}) : 'N/A'"></span>
                                        </div>
                                        <div class="text-sm text-gray-600 dark:text-gray-400">
                                            Balance: <span class="font-semibold text-gray-900 dark:text-white" x-text="'₱' + invoice.balance.toFixed(2)"></span>
                                            <span x-show="invoice.payment_status === 'partial'" class="text-xs text-amber-600 dark:text-amber-400">(partially paid)</span>
                                        </div>
                                    </div>
                                </div>
                                <template x-if="selectedSettleInvoices[invoice.id]">
                                    <div class="w-44 space-y-2" @click.stop>
                                        <div>
                                            <label class="block text-xs text-gray-500 dark:text-gray-400 mb-1">Less withholding tax</label>
                                            <div class="flex items-center gap-1 mb-1">
                                                <div class="relative w-16">
                                                    <input
                                                        type="number"
                                                        x-model.number="selectedSettleInvoices[invoice.id].rate"
                                                        @input="applySettleWithholding(invoice, selectedSettleInvoices[invoice.id].rate)"
                                                        step="0.01"
                                                        min="0"
                                                        max="100"
                                                        placeholder="0"
                                                        title="Rate applied to the net-of-VAT balance"
                                                        class="w-full pl-2 pr-5 py-1 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-teal-500 dark:bg-gray-800 dark:text-white"
                                                    >
                                                    <span class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400 text-xs">%</span>
                                                </div>
                                                <template x-for="rate in [1, 2, 5]" :key="rate">
                                                    <button
                                                        type="button"
                                                        @click="applySettleWithholding(invoice, rate)"
                                                        class="text-[10px] px-1.5 py-1 rounded"
                                                        :class="selectedSettleInvoices[invoice.id].rate === rate
                                                            ? 'bg-teal-600 text-white'
                                                            : 'bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-200 hover:bg-teal-100 dark:hover:bg-teal-800'"
                                                        x-text="rate + '%'"
                                                    ></button>
                                                </template>
                                            </div>
                                            <div class="relative">
                                                <span class="absolute left-2 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400 text-sm">₱</span>
                                                <input
                                                    type="number"
                                                    x-model.number="selectedSettleInvoices[invoice.id].withholding"
                                                    @input="selectedSettleInvoices[invoice.id].rate = ''; syncSettleCash(invoice)"
                                                    step="0.01"
                                                    min="0"
                                                    :max="invoice.balance"
                                                    class="w-full pl-6 pr-2 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-teal-500 dark:bg-gray-800 dark:text-white"
                                                >
                                            </div>
                                        </div>
                                        <div>
                                            <label class="block text-xs text-gray-500 dark:text-gray-400 mb-1">Amount to pay</label>
                                            <div class="relative">
                                                <span class="absolute left-2 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400 text-sm">₱</span>
                                                <input
                                                    type="number"
                                                    x-model.number="selectedSettleInvoices[invoice.id].amount"
                                                    step="0.01"
                                                    min="0"
                                                    :max="invoice.balance"
                                                    class="w-full pl-6 pr-2 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-teal-500 dark:bg-gray-800 dark:text-white"
                                                >
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Footer -->
            <div class="p-6 border-t border-gray-200 dark:border-gray-700 space-y-4">
                <div x-show="settleError" class="text-sm text-red-600 dark:text-red-400" x-text="settleError"></div>

                <div x-show="settleWithholdingTotal > 0" class="flex items-center justify-between px-3 text-sm text-gray-600 dark:text-gray-400">
                    <span>Less: Tax withheld (2307)</span>
                    <span x-text="'₱' + settleWithholdingTotal.toFixed(2)"></span>
                </div>

                <div class="flex items-center justify-between bg-gray-50 dark:bg-gray-700 rounded-lg p-3">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Total to Collect</span>
                    <span class="text-lg font-bold text-teal-600 dark:text-teal-400" x-text="'₱' + settleTotal.toFixed(2)"></span>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Payment Method</label>
                        <select
                            x-model="settlePaymentMethod"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-teal-500 dark:bg-gray-700 dark:text-white"
                        >
                            <option value="cash">Cash</option>
                            <option value="gcash">GCash</option>
                            <option value="paymaya">PayMaya</option>
                            <option value="card">Card</option>
                            <option value="bank">Bank Transfer</option>
                            <option value="check">Check</option>
                        </select>
                    </div>
                    <div x-show="['card','gcash','paymaya','bank','check'].includes(settlePaymentMethod)" x-cloak>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reference Number</label>
                        <input
                            type="text"
                            x-model="settleReferenceNumber"
                            placeholder="Reference / transaction number"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-teal-500 dark:bg-gray-700 dark:text-white"
                        >
                    </div>
                </div>

                <div class="flex gap-3">
                    <button
                        @click="showSettleModal = false"
                        class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                    >
                        Cancel
                    </button>
                    <button
                        @click="submitSettlement()"
                        :disabled="Object.keys(selectedSettleInvoices).length === 0 || isSettling"
                        class="flex-1 px-4 py-3 bg-teal-600 hover:bg-teal-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-xl transition font-semibold flex items-center justify-center gap-2"
                    >
                        <svg x-show="isSettling" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                        <span x-text="isSettling ? 'Processing...' : 'Confirm Settlement'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Settlement Complete Modal -->
    <div
        x-show="showSettleResultsModal"
        x-cloak
        class="fixed inset-0 bg-black/60 flex items-center justify-center z-50"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4 p-8 text-center">
            <div class="mb-4 flex justify-center">
                <div class="p-4 bg-green-100 dark:bg-green-900/30 rounded-full">
                    <svg class="w-10 h-10 text-green-600 dark:text-green-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <h3 class="text-xl font-bold text-gray-900 dark:text-white mb-2">Settlement Complete</h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4" x-text="settleResults.length + ' invoice(s) settled successfully.'"></p>

            <div class="space-y-2 mb-6 text-left">
                <template x-for="(result, index) in settleResults" :key="result.sale_id">
                    <div class="flex items-center justify-between bg-gray-50 dark:bg-gray-700 rounded-lg px-3 py-2 text-sm">
                        <div>
                            <span class="font-medium text-gray-900 dark:text-white" x-text="'Invoice #' + String(result.sale_id).padStart(6, '0')"></span>
                            <span class="text-gray-500 dark:text-gray-400" x-text="' — ₱' + result.amount.toFixed(2) + (result.withholding > 0 ? ' (+₱' + result.withholding.toFixed(2) + ' withheld)' : '')"></span>
                        </div>
                        <button
                            @click="window.open(result.print_url, '_blank'); if (!printedReceiptIndices.includes(index)) printedReceiptIndices.push(index)"
                            class="px-2 py-1 text-xs rounded-lg font-semibold transition"
                            :class="printedReceiptIndices.includes(index) ? 'bg-gray-200 dark:bg-gray-600 text-gray-500' : 'bg-teal-600 hover:bg-teal-700 text-white'"
                            x-text="printedReceiptIndices.includes(index) ? 'Printed' : 'Print'"
                        ></button>
                    </div>
                </template>
            </div>

            <div class="flex flex-col gap-2">
                <button
                    @click="printNextSettleReceipt()"
                    x-show="printedReceiptIndices.length < settleResults.length"
                    class="w-full px-4 py-3 bg-teal-600 hover:bg-teal-700 text-white rounded-xl transition font-semibold"
                >
                    <span x-text="'Print Next Receipt (' + (printedReceiptIndices.length + 1) + ' of ' + settleResults.length + ')'"></span>
                </button>
                <button
                    @click="settleResults.forEach(r => window.open(r.print_url, '_blank')); printedReceiptIndices = settleResults.map((r, i) => i)"
                    x-show="settleResults.length > 1 && printedReceiptIndices.length < settleResults.length"
                    class="w-full px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-200 dark:hover:bg-gray-600 transition text-sm font-medium"
                >
                    Print All
                </button>
                <button
                    @click="showSettleResultsModal = false; settleResults = []; printedReceiptIndices = []"
                    class="w-full px-4 py-2 bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition text-sm font-medium"
                >
                    Done
                </button>
            </div>
        </div>
    </div>

    @if($canAddExpense)
    <!-- Add Expense Modal -->
    <div
        x-show="showExpenseModal"
        x-cloak
        @keydown.escape.window="showExpenseModal = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showExpenseModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4 max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-amber-100 dark:bg-amber-900/30 rounded-full flex items-center justify-center">
                            <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3v-3m-3 3v-3m12-8v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h10l4 4z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Record Expense</h3>
                    </div>
                    <button
                        @click="showExpenseModal = false"
                        class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 touch-btn rounded-lg"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div x-show="expenseError" x-cloak class="mb-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400" x-text="expenseError"></div>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Category <span class="text-red-500">*</span></label>
                        <select
                            x-model="expenseForm.expense_category_id"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                            <option value="">Select a category...</option>
                            @foreach($expenseCategories as $expenseCategory)
                                <option value="{{ $expenseCategory->id }}">{{ $expenseCategory->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Amount <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400">₱</span>
                            <input
                                type="number"
                                x-model.number="expenseForm.amount"
                                step="0.01"
                                min="0.01"
                                placeholder="0.00"
                                class="w-full pl-8 pr-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-base"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Payment Method <span class="text-red-500">*</span></label>
                        <select
                            x-model="expenseForm.payment_method"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                            <option value="cash">Cash</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="check">Check</option>
                            <option value="credit_card">Credit Card</option>
                            <option value="gcash">GCash</option>
                            <option value="maya">Maya</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Payee / Vendor</label>
                        <input
                            type="text"
                            x-model="expenseForm.payee"
                            placeholder="Who was paid?"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                        <textarea
                            x-model="expenseForm.description"
                            rows="2"
                            placeholder="Describe the expense..."
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-amber-500 dark:bg-gray-700 dark:text-white text-base"
                        ></textarea>
                    </div>

                    <p class="text-xs text-gray-500 dark:text-gray-400">This will be recorded as pending and still counts toward today's cash reconciliation. A manager can review it later from the admin dashboard.</p>
                </div>

                <div class="flex gap-3 mt-6">
                    <button
                        @click="showExpenseModal = false"
                        class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                    >
                        Cancel
                    </button>
                    <button
                        @click="saveExpense()"
                        :disabled="isSavingExpense"
                        class="flex-1 px-4 py-3 bg-amber-600 hover:bg-amber-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-xl transition font-semibold flex items-center justify-center gap-2"
                    >
                        <svg x-show="isSavingExpense" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                        <span x-text="isSavingExpense ? 'Saving...' : 'Save Expense'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- Toast Notification -->
    <div
        x-show="showToast"
        x-cloak
        x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-2"
        class="fixed top-4 right-4 z-[70] max-w-sm w-full"
    >
        <div
            class="rounded-xl shadow-2xl p-4 flex items-start gap-3 text-white"
            :class="toastType === 'error' ? 'bg-red-600' : 'bg-green-600'"
        >
            <svg x-show="toastType !== 'error'" class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <svg x-show="toastType === 'error'" class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <p class="text-sm font-medium flex-1" x-text="toastMessage"></p>
            <button @click="showToast = false" class="text-white/80 hover:text-white">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </div>

    <!-- Manager: Void Approval Panel -->
    @if($isManager)
    <div
        x-show="showVoidApprovalsPanel"
        x-cloak
        @keydown.escape.window="showVoidApprovalsPanel = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-50"
        @click.self="showVoidApprovalsPanel = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-2xl w-full mx-4 max-h-[85vh] overflow-hidden flex flex-col">
            <div class="p-6 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="p-2 bg-orange-100 dark:bg-orange-900/30 rounded-lg">
                        <svg class="w-6 h-6 text-orange-600 dark:text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Pending Void Requests</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400" x-text="pendingVoidRequests.length + ' request(s) waiting'"></p>
                    </div>
                </div>
                <button @click="showVoidApprovalsPanel = false" class="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 rounded-lg">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-6">
                <div x-show="isLoadingVoidRequests" class="text-center py-8">
                    <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-orange-500"></div>
                </div>
                <div x-show="!isLoadingVoidRequests && pendingVoidRequests.length === 0" class="text-center py-10 text-gray-500 dark:text-gray-400">
                    No pending void requests.
                </div>
                <div class="space-y-4">
                    <template x-for="vr in pendingVoidRequests" :key="vr.id">
                        <div class="bg-orange-50 dark:bg-orange-900/10 border border-orange-200 dark:border-orange-700 rounded-xl p-4">
                            <div class="flex items-start justify-between mb-3">
                                <div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <p class="font-bold text-gray-900 dark:text-white" x-text="'Receipt #' + String(vr.sale_id).padStart(6, '0')"></p>
                                        <span x-show="vr.is_item_void" class="text-xs px-2 py-0.5 bg-orange-200 dark:bg-orange-800 text-orange-800 dark:text-orange-300 rounded font-semibold">ITEM VOID</span>
                                        <span x-show="vr.is_exchange" class="text-xs px-2 py-0.5 bg-blue-200 dark:bg-blue-800 text-blue-800 dark:text-blue-300 rounded font-semibold">ITEM EXCHANGE</span>
                                        <span x-show="vr.is_payment_void" class="text-xs px-2 py-0.5 bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-400 rounded font-semibold">PAYMENT VOID</span>
                                        <span x-show="vr.is_past_sale" class="text-xs px-2 py-0.5 bg-amber-200 dark:bg-amber-800 text-amber-800 dark:text-amber-200 rounded font-semibold"
                                              x-text="'PAST SALE' + (vr.sale_date ? ' · ' + vr.sale_date : '')"></span>
                                    </div>
                                    <p class="text-sm text-gray-600 dark:text-gray-400"><span class="font-medium">Customer:</span> <span x-text="vr.customer_name"></span></p>
                                    <template x-if="vr.is_payment_void">
                                        <div>
                                            <p class="text-sm text-gray-600 dark:text-gray-400">
                                                <span class="font-medium">Payment:</span>
                                                <span x-text="'₱' + parseFloat(vr.payment_amount).toFixed(2) + ' ' + (vr.payment_method || '').toUpperCase()
                                                    + (vr.payment_reference ? ' (Ref: ' + vr.payment_reference + ')' : '')
                                                    + (vr.payment_date ? ' — ' + vr.payment_date : '')"></span>
                                            </p>
                                            <p x-show="vr.payment_withholding > 0" class="text-sm text-gray-600 dark:text-gray-400">
                                                <span class="font-medium">Tax withheld:</span>
                                                <span x-text="'₱' + parseFloat(vr.payment_withholding).toFixed(2)"></span>
                                            </p>
                                        </div>
                                    </template>
                                    <template x-if="vr.is_item_void || vr.is_exchange">
                                        <p class="text-sm text-gray-600 dark:text-gray-400">
                                            <span class="font-medium" x-text="vr.is_exchange ? 'Remove:' : 'Item:'"></span>
                                            <span x-text="vr.item_name + ' × ' + parseFloat(vr.item_quantity) + ' — ₱' + parseFloat(vr.item_price).toFixed(2)"></span>
                                        </p>
                                    </template>
                                    <template x-if="vr.is_exchange">
                                        <div>
                                            <template x-for="(line, idx) in vr.replacements" :key="idx">
                                                <p class="text-sm text-gray-600 dark:text-gray-400">
                                                    <span class="font-medium" x-text="idx === 0 ? 'Add:' : ''"></span>
                                                    <span x-text="line.product_name + ' × ' + parseFloat(line.quantity) + ' ' + line.unit + ' — ₱' + parseFloat(line.line_total).toFixed(2)"></span>
                                                </p>
                                            </template>
                                            <p class="text-sm font-semibold"
                                               :class="vr.price_difference > 0 ? 'text-green-700 dark:text-green-400' : (vr.price_difference < 0 ? 'text-red-700 dark:text-red-400' : 'text-gray-600 dark:text-gray-400')"
                                               x-text="vr.price_difference > 0
                                                    ? 'Customer pays ₱' + Math.abs(vr.price_difference).toFixed(2)
                                                    : (vr.price_difference < 0 ? 'Refund ₱' + Math.abs(vr.price_difference).toFixed(2) : 'No price difference')"></p>
                                        </div>
                                    </template>
                                    <p class="text-sm text-gray-600 dark:text-gray-400">
                                        <span class="font-medium" x-text="(vr.is_item_void || vr.is_exchange || vr.is_payment_void) ? 'Sale total:' : 'Amount:'"></span>
                                        <span x-text="'₱' + parseFloat(vr.sale_total).toFixed(2)"></span>
                                    </p>
                                    <p class="text-sm text-gray-600 dark:text-gray-400"><span class="font-medium">Requested by:</span> <span x-text="vr.requested_by"></span></p>
                                    <p class="text-sm text-orange-700 dark:text-orange-400 mt-1"><span class="font-medium">Reason:</span> <span x-text="vr.void_reason"></span></p>
                                </div>
                                <span class="text-xs text-gray-400" x-text="vr.created_at"></span>
                            </div>
                            <!-- Already-paid money coming back: refund it in cash, or deduct it from the customer's other unpaid invoices -->
                            <template x-if="vr.refund_amount > 0 && vr.customer_open_balance > 0">
                                <div class="mb-3 p-3 bg-white dark:bg-gray-800 border border-orange-200 dark:border-orange-700 rounded-lg text-sm">
                                    <p class="font-medium text-gray-800 dark:text-gray-200 mb-2"
                                       x-text="'Hand back ₱' + parseFloat(vr.refund_amount).toFixed(2) + ' by:'"></p>
                                    <label class="flex items-center gap-2 text-gray-700 dark:text-gray-300 mb-1 cursor-pointer">
                                        <input type="radio" value="credit" x-model="vr.refund_mode" class="text-green-600">
                                        <span x-text="'Deduct from customer\'s unpaid balance (₱' + parseFloat(vr.customer_open_balance).toFixed(2) + ')'"></span>
                                    </label>
                                    <label class="flex items-center gap-2 text-gray-700 dark:text-gray-300 cursor-pointer">
                                        <input type="radio" value="cash" x-model="vr.refund_mode" class="text-green-600">
                                        <span>Refund in cash</span>
                                    </label>
                                    <p x-show="vr.refund_mode === 'credit' && vr.refund_amount > vr.customer_open_balance"
                                       class="mt-2 text-xs text-orange-700 dark:text-orange-400"
                                       x-text="'The remaining ₱' + (vr.refund_amount - vr.customer_open_balance).toFixed(2) + ' will be refunded in cash.'"></p>
                                </div>
                            </template>
                            <!-- Past sale with nothing to deduct from: say plainly that cash leaves today's drawer -->
                            <p x-show="vr.is_past_sale && vr.refund_amount > 0 && !(vr.customer_open_balance > 0)"
                               class="mb-3 p-3 bg-white dark:bg-gray-800 border border-orange-200 dark:border-orange-700 rounded-lg text-sm text-gray-700 dark:text-gray-300"
                               x-text="'₱' + parseFloat(vr.refund_amount).toFixed(2) + ' will be refunded in cash out of ' + vr.requested_by + '\'s current drawer.'"></p>
                            <div class="flex gap-2">
                                <button
                                    @click="approveVoidRequest(vr)"
                                    class="flex-1 px-3 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg transition text-sm font-semibold"
                                >
                                    Approve
                                </button>
                                <button
                                    @click="openRejectVoidModal(vr)"
                                    class="flex-1 px-3 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg transition text-sm font-semibold"
                                >
                                    Reject
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Manager: Reject Reason Modal -->
    <div
        x-show="showRejectVoidModal"
        x-cloak
        @keydown.escape.window="showRejectVoidModal = false"
        class="fixed inset-0 bg-black/60 flex items-center justify-center z-[60]"
        @click.self="showRejectVoidModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4 p-6">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4">Reject Void Request</h3>
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reason for rejection <span class="text-red-500">*</span></label>
            <input
                type="text"
                x-model="rejectVoidReason"
                placeholder="e.g. Not authorized, sale is valid..."
                class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-red-500 dark:bg-gray-700 dark:text-white text-base mb-4"
                @keydown.enter="confirmRejectVoid()"
            >
            <div class="flex gap-3">
                <button @click="showRejectVoidModal = false; rejectVoidReason = ''"
                    class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 transition font-semibold">
                    Cancel
                </button>
                <button @click="confirmRejectVoid()"
                    :disabled="!rejectVoidReason.trim()"
                    class="flex-1 px-4 py-3 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white rounded-xl transition font-semibold">
                    Reject
                </button>
            </div>
        </div>
    </div>
    @endif

    <!-- Add Cash to Drawer Modal -->
    <div
        x-show="showAddCashModal"
        x-cloak
        @keydown.escape.window="showAddCashModal = false"
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-[60]"
        @click.self="showAddCashModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full mx-4 max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-emerald-100 dark:bg-emerald-900/30 rounded-full flex items-center justify-center">
                            <svg class="w-5 h-5 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v6m3-3H9m11 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">Add Cash to Drawer</h3>
                    </div>
                    <button
                        @click="showAddCashModal = false"
                        class="p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 touch-btn rounded-lg"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Add extra starting money to the drawer without closing the register — e.g. topping up change mid-shift.</p>

                <div x-show="addCashError" x-cloak class="mb-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400" x-text="addCashError"></div>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Amount <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400">₱</span>
                            <input
                                type="number"
                                x-model.number="addCashForm.amount"
                                step="0.01"
                                min="0.01"
                                placeholder="0.00"
                                @keydown.enter="submitAddCash()"
                                autofocus
                                class="w-full pl-8 pr-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-emerald-500 dark:bg-gray-700 dark:text-white text-base"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reason (optional)</label>
                        <input
                            type="text"
                            x-model="addCashForm.reason"
                            placeholder="e.g. Added change from the office"
                            class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:ring-2 focus:ring-emerald-500 dark:bg-gray-700 dark:text-white text-base"
                        >
                    </div>
                </div>

                <div class="flex gap-3 mt-6">
                    <button
                        @click="showAddCashModal = false"
                        class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-xl hover:bg-gray-300 dark:hover:bg-gray-600 transition font-semibold"
                    >
                        Cancel
                    </button>
                    <button
                        @click="submitAddCash()"
                        :disabled="isAddingCash"
                        class="flex-1 px-4 py-3 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-xl transition font-semibold flex items-center justify-center gap-2"
                    >
                        <svg x-show="isAddingCash" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                        <span x-text="isAddingCash ? 'Adding...' : 'Add Cash'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Open Register Modal -->
    <div
        x-show="showOpenRegisterModal"
        x-cloak
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-[60]"
    >
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-md w-full mx-4">
            <div class="p-6">
                <div class="text-center mb-6">
                    <div class="mx-auto w-16 h-16 bg-blue-100 dark:bg-blue-900 rounded-full flex items-center justify-center mb-4">
                        <svg class="w-8 h-8 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 dark:text-white">Open Register</h3>
                    <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">Enter the starting cash amount to begin your shift</p>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Opening Cash Amount</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400 font-medium">₱</span>
                        <input
                            type="number"
                            x-model.number="openingAmountInput"
                            step="0.01"
                            min="0"
                            class="w-full pl-8 pr-4 py-3 text-lg border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            placeholder="0.00"
                            @keydown.enter="openRegisterSession()"
                            autofocus
                        >
                    </div>
                </div>

                <template x-if="registerError">
                    <p class="text-sm text-red-600 dark:text-red-400 mb-4" x-text="registerError"></p>
                </template>

                <button
                    @click="openRegisterSession()"
                    :disabled="isOpeningRegister"
                    class="w-full px-4 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition font-medium disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    <span x-show="!isOpeningRegister">Open Register</span>
                    <span x-show="isOpeningRegister">Opening...</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Close Register Modal -->
    <div
        x-show="showCloseRegisterModal"
        x-cloak
        class="fixed inset-0 bg-black/50 flex items-center justify-center z-[60]"
        @click.self="showCloseRegisterModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl max-w-lg w-full mx-4 max-h-[95vh] overflow-y-auto">
            <div class="p-6">
                <div class="text-center mb-6">
                    <h3 class="text-xl font-bold text-gray-900 dark:text-white">Close Register</h3>
                    <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">Review your shift summary and enter actual cash count</p>
                </div>

                <!-- Session Summary -->
                <div class="bg-gray-50 dark:bg-gray-700/50 rounded-lg p-4 mb-4 space-y-3">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600 dark:text-gray-400">Opening Amount</span>
                        <span class="font-medium text-gray-900 dark:text-white" x-text="'₱' + registerOpeningAmount.toLocaleString('en-PH', {minimumFractionDigits: 2})"></span>
                    </div>
                    <template x-if="registerTotalAdjustments > 0">
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-600 dark:text-gray-400">Cash Added Mid-Shift</span>
                            <span class="font-medium text-gray-900 dark:text-white" x-text="'₱' + registerTotalAdjustments.toLocaleString('en-PH', {minimumFractionDigits: 2})"></span>
                        </div>
                    </template>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600 dark:text-gray-400">Total Collections</span>
                        <span class="font-medium text-gray-900 dark:text-white" x-text="'₱' + registerTotalSales.toLocaleString('en-PH', {minimumFractionDigits: 2})"></span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600 dark:text-gray-400">Cash Collected</span>
                        <span class="font-medium text-gray-900 dark:text-white" x-text="'₱' + registerTotalCashSales.toLocaleString('en-PH', {minimumFractionDigits: 2})"></span>
                    </div>
                    <template x-if="registerTotalCashExpenses > 0">
                        <div class="flex justify-between text-sm">
                            <span class="text-gray-600 dark:text-gray-400">Less: Cash Expenses</span>
                            <span class="font-medium text-red-600 dark:text-red-400" x-text="'−₱' + registerTotalCashExpenses.toLocaleString('en-PH', {minimumFractionDigits: 2})"></span>
                        </div>
                    </template>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600 dark:text-gray-400">Total Transactions</span>
                        <span class="font-medium text-gray-900 dark:text-white" x-text="registerTotalTransactions"></span>
                    </div>
                    <div class="border-t border-gray-200 dark:border-gray-600 pt-3 flex justify-between">
                        <span class="font-semibold text-gray-900 dark:text-white">Expected Cash on Hand</span>
                        <span class="font-bold text-blue-600 dark:text-blue-400" x-text="'₱' + registerExpectedCash.toLocaleString('en-PH', {minimumFractionDigits: 2})"></span>
                    </div>
                </div>

                <!-- Cash Breakdown: count each bill/coin; the total is the actual cash count -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Cash Breakdown</label>
                    <div class="border border-gray-200 dark:border-gray-600 rounded-lg overflow-hidden">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-700/50 text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="px-3 py-2 text-left font-medium">Denomination</th>
                                    <th class="px-3 py-2 text-center font-medium">Pieces</th>
                                    <th class="px-3 py-2 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                <template x-for="denomination in cashDenominations" :key="denomination">
                                    <tr>
                                        <td class="px-3 py-1 font-medium text-gray-900 dark:text-white" x-text="'₱' + formatDenomination(denomination)"></td>
                                        <td class="px-3 py-1">
                                            <input
                                                type="number"
                                                min="0"
                                                step="1"
                                                inputmode="numeric"
                                                x-model="cashCounts[denomination]"
                                                @input="recalcCashCount()"
                                                @focus="$event.target.select()"
                                                class="w-24 mx-auto block px-2 py-1 text-center border border-gray-300 dark:border-gray-600 rounded bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                                placeholder="0"
                                            >
                                        </td>
                                        <td class="px-3 py-1 text-right tabular-nums text-gray-700 dark:text-gray-300" x-text="'₱' + (cashLineCentavos(denomination) / 100).toLocaleString('en-PH', {minimumFractionDigits: 2})"></td>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot class="bg-gray-50 dark:bg-gray-700/50">
                                <tr>
                                    <td colspan="2" class="px-3 py-2 font-semibold text-gray-900 dark:text-white">Actual Cash Count</td>
                                    <td class="px-3 py-2 text-right text-lg font-bold text-gray-900 dark:text-white tabular-nums" x-text="'₱' + (closingAmountInput || 0).toLocaleString('en-PH', {minimumFractionDigits: 2})"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- Empty-drawer warning: closing at ₱0 while cash is expected -->
                <template x-if="!(closingAmountInput > 0) && registerExpectedCash > 0">
                    <div class="mb-4 p-3 rounded-lg bg-red-50 dark:bg-red-900/30">
                        <p class="text-sm font-medium text-red-700 dark:text-red-300">
                            Actual Cash Count is ₱0.00, but
                            <span x-text="'₱' + registerExpectedCash.toLocaleString('en-PH', {minimumFractionDigits: 2})"></span>
                            should be in the drawer. Count the cash and enter the amount above.
                        </p>
                        <label class="mt-2 flex items-center gap-2 text-sm text-red-700 dark:text-red-300">
                            <input type="checkbox" x-model="confirmEmptyDrawer" class="rounded border-red-300">
                            I counted it and the drawer is really empty
                        </label>

                        <!-- Manager approval for the ₱0 override (managers approve their own) -->
                        <template x-if="confirmEmptyDrawer && !isManager">
                            <div class="mt-3 pt-3 border-t border-red-200 dark:border-red-800 space-y-2">
                                <p class="text-xs font-semibold uppercase tracking-wide text-red-700 dark:text-red-300">Manager approval required</p>
                                <input
                                    type="email"
                                    x-model="managerApprovalEmail"
                                    autocomplete="off"
                                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm"
                                    placeholder="Manager email"
                                >
                                <input
                                    type="password"
                                    x-model="managerApprovalPassword"
                                    autocomplete="new-password"
                                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm"
                                    placeholder="Manager password"
                                >
                            </div>
                        </template>
                    </div>
                </template>

                <!-- Discrepancy Display -->
                <template x-if="closingAmountInput > 0">
                    <div class="mb-4 p-3 rounded-lg" :class="registerDiscrepancy >= 0 ? 'bg-green-50 dark:bg-green-900/30' : 'bg-red-50 dark:bg-red-900/30'">
                        <div class="flex justify-between items-center">
                            <span class="text-sm font-medium" :class="registerDiscrepancy >= 0 ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300'">
                                <span x-show="registerDiscrepancy > 0">Overage</span>
                                <span x-show="registerDiscrepancy < 0">Shortage</span>
                                <span x-show="registerDiscrepancy === 0">Balanced</span>
                            </span>
                            <span class="font-bold" :class="registerDiscrepancy >= 0 ? 'text-green-700 dark:text-green-300' : 'text-red-700 dark:text-red-300'" x-text="'₱' + Math.abs(registerDiscrepancy).toLocaleString('en-PH', {minimumFractionDigits: 2})"></span>
                        </div>
                    </div>
                </template>

                <!-- Notes -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Notes (optional)</label>
                    <textarea
                        x-model="closingNotes"
                        rows="2"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm"
                        placeholder="Any notes about this shift..."
                    ></textarea>
                </div>

                <template x-if="registerError">
                    <p class="text-sm text-red-600 dark:text-red-400 mb-4" x-text="registerError"></p>
                </template>

                <div class="flex gap-3">
                    <button
                        @click="showCloseRegisterModal = false"
                        class="flex-1 px-4 py-3 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-300 dark:hover:bg-gray-600 transition font-medium"
                    >
                        Cancel
                    </button>
                    <button
                        @click="closeRegisterSession()"
                        :disabled="isClosingRegister"
                        class="flex-1 px-4 py-3 bg-red-600 text-white rounded-lg hover:bg-red-700 transition font-medium disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span x-show="!isClosingRegister">Close Register</span>
                        <span x-show="isClosingRegister">Closing...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Register Overlay (blocks POS when register is closed) -->
    <div
        x-show="!registerOpen && !showOpenRegisterModal"
        x-cloak
        class="fixed inset-0 bg-black/70 flex items-center justify-center z-50"
    >
        <div class="text-center">
            <svg class="w-16 h-16 text-gray-400 mx-auto mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
            <p class="text-white text-lg font-medium">Register is closed</p>
            <button
                @click="showOpenRegisterModal = true"
                class="mt-4 px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition font-medium"
            >
                Open Register
            </button>
        </div>
    </div>

    <script>
        function posSystem() {
            return {
                products: @json($products),
                customers: @json($customers),
                filteredProducts: [],
                cart: @json($quotationCart ?: []),
                searchQuery: '',
                selectedCategory: '',
                selectedCustomer: @json($quotationCustomerId ?: ''),
                quotationId: @json($quotationId),
                showPaymentModal: false,
                showSuccessModal: false,
                showClearCartModal: false,
                showWeightModal: false,
                showOutOfStockModal: false,
                showMobileCart: false,
                showAddCustomerModal: false,
                showQuotationModal: false,
                showQuotationSuccessModal: false,
                showReprintModal: false,
                showReprintTypeModal: false,
                isManager: @json($isManager),
                showVoidModal: false,
                saleToVoid: null,
                voidReason: '',
                isVoiding: false,
                showVoidItemModal: false,
                itemToVoid: null,
                showVoidPaymentModal: false,
                paymentToVoid: null, // a Settle Invoice payment: {id, sale_id, amount, withholding, payment_method, created_at}
                voidPollTarget: 'sale', // 'sale' | 'item' | 'exchange' — which flow the pending request belongs to
                // Exchange item flow (swap a line item of a completed sale for one or more replacements)
                showExchangeItemModal: false,
                itemToExchange: null,
                exchangeSearchQuery: '',
                exchangeProduct: null,
                exchangeQuantity: 1,
                exchangeUnit: '',
                exchangeUnitPrice: 0,
                exchangeItems: [], // lines added to this exchange so far: {product_id, product_name, quantity, unit, unit_price}
                exchangeReason: '',
                isExchanging: false,
                // Cashier waiting flow
                showVoidWaitingModal: false,
                showVoidRejectedModal: false,
                currentVoidRequestId: null,
                voidPollInterval: null,
                voidRejectionReason: '',
                // Manager approval panel
                showVoidApprovalsPanel: false,
                pendingVoidRequests: [],
                isLoadingVoidRequests: false,
                pendingVoidCount: 0,
                pendingCountPollInterval: null,
                showRejectVoidModal: false,
                rejectVoidReason: '',
                voidRequestToReject: null,
                outOfStockTitle: '',
                outOfStockMessage: '',
                outOfStockProduct: '',
                recentSales: [],
                filteredRecentSales: [],
                reprintSearchQuery: '',
                reprintDateFrom: '',
                reprintDateTo: '',
                reprintSearchDebounce: null,
                isLoadingRecentSales: false,
                selectedSaleForReprint: null,
                isProcessing: false,
                saleToken: null,
                isCreatingQuotation: false,
                isSavingCustomer: false,
                customerError: '',
                quotationError: '',
                quotationNotes: '',
                quotationValidDays: 30,
                quotationDownPayment: 0,
                lastQuotationNumber: '',
                lastQuotationPrintUrl: '',
                lastSaleId: null,
                newCustomer: {
                    name: '',
                    phone: '',
                    email: '',
                    address: ''
                },
                paymentMethod: 'cash',
                referenceNumber: '',
                paymentTermDays: 5,
                downPayment: @json($quotationDownPayment ?: 0),
                downPaymentMethod: 'cash',
                deliveryFee: 0,
                addSurcharge: false,
                cashReceived: 0,
                change: 0,
                lastSaleTotal: 0,
                currentDateTime: '',
                pendingProduct: null,
                weightValue: 0,
                weightUnit: 'kilo',
                calculatedWeightPrice: 0,
                showCustomItemModal: false,
                customItemError: '',
                customItem: {
                    name: '',
                    quantity: 1,
                    unit: 'piece',
                    unit_price: 0,
                    total: 0
                },

                // Cash Register
                registerOpen: @json($registerSession !== null),
                registerSessionId: @json($registerSession?->id),
                registerOpeningAmount: @json($registerSession ? (float)$registerSession->opening_amount : 0),
                registerTotalSales: @json($registerSession ? (float)$registerSession->total_sales : 0),
                registerTotalCashSales: @json($registerSession ? (float)$registerSession->total_cash_sales : 0),
                registerTotalTransactions: @json($registerSession ? (int)$registerSession->total_transactions : 0),
                registerTotalAdjustments: @json($registerSession ? (float)$registerTotalAdjustments : 0),
                registerTotalCashExpenses: @json($registerSession ? (float)$registerTotalCashExpenses : 0),
                showOpenRegisterModal: @json($registerSession === null),
                showCloseRegisterModal: false,
                showAddCashModal: false,
                openingAmountInput: 0,
                closingAmountInput: 0,
                cashDenominations: @json(\App\Models\CashRegisterSession::DENOMINATIONS),
                cashCounts: {},
                closingNotes: '',
                confirmEmptyDrawer: false,
                managerApprovalEmail: '',
                managerApprovalPassword: '',
                addCashForm: { amount: '', reason: '' },
                isOpeningRegister: false,
                isClosingRegister: false,
                isAddingCash: false,
                registerError: '',
                addCashError: '',

                // Settle Outstanding Invoice
                showSettleModal: false,
                settleCustomerId: '',
                isLoadingOutstanding: false,
                settleOutstandingInvoices: [],
                selectedSettleInvoices: {},
                settlePaymentMethod: 'cash',
                settleReferenceNumber: '',
                isSettling: false,
                settleError: '',
                settleResults: [],
                showSettleResultsModal: false,
                printedReceiptIndices: [],

                // Record Expense
                showExpenseModal: false,
                expenseForm: {
                    expense_category_id: '',
                    amount: '',
                    payment_method: 'cash',
                    payee: '',
                    description: ''
                },
                isSavingExpense: false,
                expenseError: '',

                // Toast Notification
                showToast: false,
                toastMessage: '',
                toastType: 'success',
                toastTimeout: null,

                init() {
                    this.filteredProducts = this.products;
                    this.updateDateTime();
                    setInterval(() => this.updateDateTime(), 1000);

                    // Refresh CSRF token every 90 minutes to prevent session expiry issues
                    setInterval(async () => {
                        try {
                            const res = await fetch('/pos/csrf-token');
                            const data = await res.json();
                            document.querySelector('meta[name="csrf-token"]').setAttribute('content', data.token);
                        } catch (e) {}
                    }, 90 * 60 * 1000);

                    // Watch for reprint modal opening
                    this.$watch('showReprintModal', (value) => {
                        if (value && this.recentSales.length === 0) {
                            this.fetchRecentSales();
                        }
                    });

                    // Manager: poll pending void count every 10s
                    if (this.isManager) {
                        this.fetchPendingVoidCount();
                        this.pendingCountPollInterval = setInterval(() => {
                            this.fetchPendingVoidCount();
                        }, 10000);
                    }
                },

                get registerExpectedCash() {
                    return this.registerOpeningAmount + this.registerTotalCashSales + this.registerTotalAdjustments - this.registerTotalCashExpenses;
                },

                get registerDiscrepancy() {
                    return this.closingAmountInput - this.registerExpectedCash;
                },

                async openRegisterSession() {
                    if (this.openingAmountInput < 0) {
                        this.registerError = 'Opening amount cannot be negative';
                        return;
                    }

                    this.isOpeningRegister = true;
                    this.registerError = '';

                    try {
                        const response = await fetch('/pos/register/open', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                opening_amount: parseFloat(this.openingAmountInput) || 0
                            })
                        });

                        const data = await response.json();

                        if (data.success) {
                            this.registerOpen = true;
                            this.registerSessionId = data.session.id;
                            this.registerOpeningAmount = parseFloat(data.session.opening_amount);
                            this.registerTotalSales = 0;
                            this.registerTotalCashSales = 0;
                            this.registerTotalTransactions = 0;
                            this.registerTotalAdjustments = 0;
                            this.registerTotalCashExpenses = 0;
                            this.showOpenRegisterModal = false;
                            this.openingAmountInput = 0;
                        } else {
                            this.registerError = data.message || 'Failed to open register';
                        }
                    } catch (error) {
                        this.registerError = 'Error opening register: ' + error.message;
                    } finally {
                        this.isOpeningRegister = false;
                    }
                },

                openAddCashModal() {
                    this.addCashForm = { amount: '', reason: '' };
                    this.addCashError = '';
                    this.showAddCashModal = true;
                },

                async submitAddCash() {
                    this.addCashError = '';

                    if (!this.addCashForm.amount || this.addCashForm.amount <= 0) {
                        this.addCashError = 'Please enter a valid amount';
                        return;
                    }

                    this.isAddingCash = true;

                    try {
                        const response = await fetch('/pos/register/add-cash', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify(this.addCashForm)
                        });

                        const data = await response.json();

                        if (data.success) {
                            this.registerTotalAdjustments = parseFloat(data.total_adjustments);
                            this.showAddCashModal = false;
                            this.notify(`Added ₱${parseFloat(data.adjustment.amount).toFixed(2)} to the drawer`);
                        } else {
                            this.addCashError = data.message || 'Failed to add cash';
                            this.notify(this.addCashError, 'error');
                        }
                    } catch (error) {
                        this.addCashError = 'Error adding cash: ' + error.message;
                        this.notify(this.addCashError, 'error');
                    } finally {
                        this.isAddingCash = false;
                    }
                },

                // Peso value of one denomination line (count × bill/coin), in centavos
                // so 0.25 coins don't drift.
                cashLineCentavos(denomination) {
                    const count = Math.max(0, parseInt(this.cashCounts[denomination]) || 0);
                    return Math.round(parseFloat(denomination) * 100) * count;
                },

                formatDenomination(denomination) {
                    const value = parseFloat(denomination);
                    return value < 1 ? value.toFixed(2) : value.toLocaleString('en-PH');
                },

                recalcCashCount() {
                    const centavos = this.cashDenominations.reduce((sum, d) => sum + this.cashLineCentavos(d), 0);
                    this.closingAmountInput = centavos / 100;
                },

                openCloseRegisterModal() {
                    this.closingAmountInput = 0;
                    this.cashCounts = Object.fromEntries(this.cashDenominations.map(d => [d, '']));
                    this.closingNotes = '';
                    this.confirmEmptyDrawer = false;
                    this.managerApprovalEmail = '';
                    this.managerApprovalPassword = '';
                    this.registerError = '';
                    this.showCloseRegisterModal = true;
                },

                async closeRegisterSession() {
                    if (this.closingAmountInput < 0) {
                        this.registerError = 'Closing amount cannot be negative';
                        return;
                    }

                    if (!(this.closingAmountInput > 0) && this.registerExpectedCash > 0 && !this.confirmEmptyDrawer) {
                        this.registerError = 'Enter the actual cash count, or tick the box confirming the drawer is empty.';
                        return;
                    }

                    const needsManagerApproval = !(this.closingAmountInput > 0) && this.registerExpectedCash > 0 && !this.isManager;

                    if (needsManagerApproval && (!this.managerApprovalEmail || !this.managerApprovalPassword)) {
                        this.registerError = 'A manager must enter their email and password to approve closing at ₱0.00.';
                        return;
                    }

                    this.isClosingRegister = true;
                    this.registerError = '';

                    try {
                        const response = await fetch('/pos/register/close', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                closing_amount: parseFloat(this.closingAmountInput) || 0,
                                cash_breakdown: Object.fromEntries(
                                    this.cashDenominations.map(d => [d, Math.max(0, parseInt(this.cashCounts[d]) || 0)])
                                ),
                                notes: this.closingNotes || null,
                                confirm_empty_drawer: this.confirmEmptyDrawer,
                                manager_email: needsManagerApproval ? this.managerApprovalEmail : null,
                                manager_password: needsManagerApproval ? this.managerApprovalPassword : null
                            })
                        });

                        const data = await response.json();
                        this.managerApprovalPassword = '';

                        if (data.success) {
                            this.registerOpen = false;
                            this.registerSessionId = null;
                            this.registerOpeningAmount = 0;
                            this.registerTotalSales = 0;
                            this.registerTotalCashSales = 0;
                            this.registerTotalTransactions = 0;
                            this.registerTotalAdjustments = 0;
                            this.registerTotalCashExpenses = 0;
                            this.showCloseRegisterModal = false;
                            this.showOpenRegisterModal = true;

                            if (data.report_url) {
                                window.open(data.report_url, '_blank');
                            }
                        } else {
                            this.registerError = data.message || 'Failed to close register';
                        }
                    } catch (error) {
                        this.registerError = 'Error closing register: ' + error.message;
                    } finally {
                        this.isClosingRegister = false;
                    }
                },

                getAvailableStock(productId, excludeIndex = null) {
                    const product = this.products.find(p => p.id === productId);
                    if (!product) return 0;

                    const originalStock = product.inventory?.quantity || 0;
                    // A product can have multiple cart lines when sold under different
                    // units (e.g. one line in Meter, another in Roll) - sum all of them,
                    // each converted to the base unit, to know the true remaining stock.
                    const quantityInCart = this.cart.reduce((sum, item, index) => {
                        if (item.id !== productId || index === excludeIndex) {
                            return sum;
                        }
                        return sum + item.quantity * (item.unit_factor || 1);
                    }, 0);

                    return originalStock - quantityInCart;
                },

                updateDateTime() {
                    const now = new Date();
                    this.currentDateTime = now.toLocaleString('en-PH', {
                        timeZone: 'Asia/Manila',
                        month: 'short',
                        day: 'numeric',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit'
                    });
                },

                filterProducts() {
                    this.filteredProducts = this.products.filter(product => {
                        const matchesSearch = product.name.toLowerCase().includes(this.searchQuery.toLowerCase());
                        const matchesCategory = !this.selectedCategory || product.category_id == this.selectedCategory;
                        return matchesSearch && matchesCategory;
                    });
                },

                addToCart(product) {
                    // For weight-based products, or products with additional sellable
                    // units configured (e.g. sold per Meter and per Roll), show the
                    // quantity/unit selector.
                    if (product.unit !== 'piece' || (product.units || []).length > 1) {
                        this.pendingProduct = product;
                        this.weightValue = 1;
                        this.weightUnit = product.unit;
                        this.calculatedWeightPrice = product.price;
                        this.showWeightModal = true;
                        return;
                    }

                    // For piece-based products, add directly
                    const existingItem = this.cart.find(item => item.id === product.id);
                    const availableStock = this.getAvailableStock(product.id);

                    if (existingItem) {
                        if (availableStock > 0) {
                            existingItem.quantity += 1;
                        } else {
                            this.showStockAlert('Not Enough Stock', 'There is not enough stock available to add more of this item.', product.name);
                        }
                    } else {
                        if (availableStock > 0) {
                            this.cart.push({
                                id: product.id,
                                name: product.name,
                                price: parseFloat(product.price),
                                unit_price: parseFloat(product.price),
                                discount: 0,
                                discountIsFlat: false,
                                unit: product.unit,
                                unit_factor: 1,
                                quantity: 1,
                                maxStock: product.inventory?.quantity || 0
                            });
                        } else {
                            this.showStockAlert('Out of Stock', 'This product is currently out of stock and cannot be added to cart.', product.name);
                        }
                    }
                },

                showStockAlert(title, message, productName = '') {
                    this.outOfStockTitle = title;
                    this.outOfStockMessage = message;
                    this.outOfStockProduct = productName;
                    this.showOutOfStockModal = true;
                    
                    // Speak the alert using Web Speech API
                    if ('speechSynthesis' in window) {
                        const utterance = new SpeechSynthesisUtterance(productName ? `${title}. ${productName}` : title);
                        utterance.rate = 1;
                        utterance.pitch = 1;
                        utterance.volume = 1;
                        speechSynthesis.speak(utterance);
                    }
                },

                resetCustomerForm() {
                    this.newCustomer = {
                        name: '',
                        phone: '',
                        email: '',
                        address: ''
                    };
                    this.customerError = '';
                },

                async saveCustomer() {
                    if (!this.newCustomer.name.trim()) {
                        this.customerError = 'Customer name is required';
                        return;
                    }

                    this.isSavingCustomer = true;
                    this.customerError = '';

                    try {
                        const response = await fetch('/pos/customer', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify(this.newCustomer)
                        });

                        const data = await response.json();

                        if (data.success) {
                            // Add the new customer to the list
                            this.customers.push(data.customer);
                            // Select the new customer
                            this.selectedCustomer = data.customer.id;
                            // Close modal and reset form
                            this.showAddCustomerModal = false;
                            this.resetCustomerForm();
                        } else {
                            this.customerError = data.message || 'Failed to add customer';
                        }
                    } catch (error) {
                        this.customerError = 'Error adding customer: ' + error.message;
                    } finally {
                        this.isSavingCustomer = false;
                    }
                },

                calculateWeightPrice() {
                    if (!this.pendingProduct || !this.weightValue) {
                        this.calculatedWeightPrice = 0;
                        return;
                    }

                    // Alt units (e.g. Roll) have their own configured price - it's not
                    // derived from the base unit's price.
                    const altUnit = (this.pendingProduct.units || []).find(u => u.unit === this.weightUnit && u.unit !== this.pendingProduct.unit);
                    if (altUnit) {
                        this.calculatedWeightPrice = parseFloat(altUnit.price) * this.weightValue;
                        return;
                    }

                    const basePrice = parseFloat(this.pendingProduct.price);
                    let quantity = this.weightValue;

                    // Convert to base unit if needed
                    if (this.pendingProduct.unit === 'kilo' && this.weightUnit === 'gram') {
                        quantity = this.weightValue / 1000;
                    } else if (this.pendingProduct.unit === 'liter' && this.weightUnit === 'milliliter') {
                        quantity = this.weightValue / 1000;
                    } else if (this.pendingProduct.unit === 'meter' && this.weightUnit === 'foot') {
                        quantity = this.weightValue / 3.28084;
                    } else if (this.pendingProduct.unit === 'foot' && this.weightUnit === 'meter') {
                        quantity = this.weightValue * 3.28084;
                    }

                    this.calculatedWeightPrice = basePrice * quantity;
                },

                addPendingProductToCart() {
                    if (!this.pendingProduct || !this.weightValue) {
                        alert('Please enter a valid quantity');
                        return;
                    }

                    const availableStock = this.getAvailableStock(this.pendingProduct.id);

                    // Alt units (e.g. Roll) keep their own native quantity/unit/price in
                    // the cart - only the stock check is scaled to the base unit.
                    const altUnit = (this.pendingProduct.units || []).find(u => u.unit === this.weightUnit && u.unit !== this.pendingProduct.unit);
                    if (altUnit) {
                        const factor = parseFloat(altUnit.factor) || 1;

                        if (this.weightValue * factor > availableStock) {
                            alert('Not enough stock available');
                            return;
                        }

                        const existingAltItem = this.cart.find(item => item.id === this.pendingProduct.id && item.unit === altUnit.unit);

                        if (existingAltItem) {
                            existingAltItem.quantity += this.weightValue;
                        } else {
                            this.cart.push({
                                id: this.pendingProduct.id,
                                name: this.pendingProduct.name,
                                price: parseFloat(altUnit.price),
                                unit_price: parseFloat(altUnit.price),
                                discount: 0,
                                discountIsFlat: false,
                                unit: altUnit.unit,
                                unit_factor: factor,
                                quantity: this.weightValue,
                                maxStock: this.pendingProduct.inventory?.quantity || 0
                            });
                        }

                        this.showWeightModal = false;
                        this.pendingProduct = null;
                        this.weightValue = 0;
                        this.calculatedWeightPrice = 0;
                        return;
                    }

                    let quantity = this.weightValue;

                    // Convert to base unit if needed
                    if (this.pendingProduct.unit === 'kilo' && this.weightUnit === 'gram') {
                        quantity = this.weightValue / 1000;
                    } else if (this.pendingProduct.unit === 'liter' && this.weightUnit === 'milliliter') {
                        quantity = this.weightValue / 1000;
                    } else if (this.pendingProduct.unit === 'meter' && this.weightUnit === 'foot') {
                        quantity = this.weightValue / 3.28084;
                    } else if (this.pendingProduct.unit === 'foot' && this.weightUnit === 'meter') {
                        quantity = this.weightValue * 3.28084;
                    }

                    if (quantity > availableStock) {
                        alert('Not enough stock available');
                        return;
                    }

                    const existingItem = this.cart.find(item => item.id === this.pendingProduct.id && item.unit === this.pendingProduct.unit);

                    if (existingItem) {
                        existingItem.quantity += quantity;
                    } else {
                        this.cart.push({
                            id: this.pendingProduct.id,
                            name: this.pendingProduct.name,
                            price: parseFloat(this.pendingProduct.price),
                            unit_price: parseFloat(this.pendingProduct.price),
                            discount: 0,
                            discountIsFlat: false,
                            unit: this.pendingProduct.unit,
                            unit_factor: 1,
                            quantity: quantity,
                            maxStock: this.pendingProduct.inventory?.quantity || 0
                        });
                    }

                    this.showWeightModal = false;
                    this.pendingProduct = null;
                    this.weightValue = 0;
                    this.calculatedWeightPrice = 0;
                },

                updateQuantity(index, change) {
                    const item = this.cart[index];
                    const newQuantity = item.quantity + change;

                    if (newQuantity <= 0) {
                        this.removeFromCart(index);
                    } else {
                        const factor = item.unit_factor || 1;
                        const availableStock = this.getAvailableStock(item.id, index) + item.quantity * factor;

                        if (newQuantity * factor <= availableStock) {
                            item.quantity = newQuantity;
                        } else {
                            alert('Not enough stock available');
                        }
                    }
                },

                setQuantity(index, value) {
                    const item = this.cart[index];
                    let newQuantity = parseFloat(value);

                    if (isNaN(newQuantity) || newQuantity <= 0) {
                        newQuantity = 1;
                    }

                    if (item.unit === 'piece') {
                        newQuantity = Math.round(newQuantity);
                    }

                    const factor = item.unit_factor || 1;
                    const availableStock = this.getAvailableStock(item.id, index) + item.quantity * factor;

                    if (newQuantity * factor <= availableStock) {
                        item.quantity = newQuantity;
                    } else {
                        item.quantity = availableStock / factor;
                        alert('Not enough stock. Set to maximum available: ' + (availableStock / factor));
                    }
                },

                removeFromCart(index) {
                    this.cart.splice(index, 1);
                },

                calculateItemPrice(item) {
                    // For weight/liquid units (kilo, gram, liter, milliliter),
                    // calculate price proportionally based on quantity
                    const raw = item.unit_price * item.quantity;
                    return raw - this.itemDiscountAmount(item);
                },

                itemDiscountAmount(item) {
                    // By default the entered amount is per piece (× quantity);
                    // "flat total" treats it as the whole line's discount instead.
                    const raw = item.unit_price * item.quantity;
                    const entered = item.discount || 0;
                    const effective = item.discountIsFlat ? entered : entered * item.quantity;
                    return Math.min(effective, raw);
                },

                clearCart() {
                    if (this.cart.length > 0) {
                        this.showClearCartModal = true;
                    }
                },

                confirmClearCart() {
                    this.cart = [];
                    this.showClearCartModal = false;
                },

                calculateChange() {
                    this.change = this.cashReceived - this.grandTotal;
                },

                // Re-prefill cash received when the surcharge toggles so the amount
                // tendered tracks the new grand total.
                refreshCashReceived() {
                    this.cashReceived = parseFloat(this.grandTotal.toFixed(2));
                    this.calculateChange();
                },

                processPayment() {
                    this.deliveryFee = 0;
                    this.addSurcharge = false;
                    this.downPayment = 0;
                    this.downPaymentMethod = 'cash';
                    this.showPaymentModal = true;
                    this.cashReceived = this.grandTotal;
                    this.calculateChange();
                },

                notify(message, type = 'success') {
                    clearTimeout(this.toastTimeout);
                    this.toastMessage = message;
                    this.toastType = type;
                    this.showToast = true;
                    this.toastTimeout = setTimeout(() => { this.showToast = false; }, 4000);
                },

                openExpenseModal() {
                    this.expenseForm = {
                        expense_category_id: '',
                        amount: '',
                        payment_method: 'cash',
                        payee: '',
                        description: ''
                    };
                    this.expenseError = '';
                    this.showExpenseModal = true;
                },

                async saveExpense() {
                    this.expenseError = '';

                    if (!this.expenseForm.expense_category_id) {
                        this.expenseError = 'Please select a category';
                        return;
                    }
                    if (!this.expenseForm.amount || this.expenseForm.amount <= 0) {
                        this.expenseError = 'Please enter a valid amount';
                        return;
                    }

                    this.isSavingExpense = true;

                    try {
                        const response = await fetch('/pos/expense', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify(this.expenseForm)
                        });

                        const data = await response.json();

                        if (data.success) {
                            this.showExpenseModal = false;
                            if (data.total_cash_expenses !== undefined) {
                                this.registerTotalCashExpenses = parseFloat(data.total_cash_expenses) || 0;
                            }
                            this.notify(`Expense recorded (${data.expense.reference_number}) — ₱${parseFloat(data.expense.amount).toFixed(2)}`);
                        } else {
                            this.expenseError = data.message || 'Failed to record expense';
                            this.notify(this.expenseError, 'error');
                        }
                    } catch (error) {
                        this.expenseError = 'Error recording expense: ' + error.message;
                        this.notify(this.expenseError, 'error');
                    } finally {
                        this.isSavingExpense = false;
                    }
                },

                async confirmPayment() {
                    // Guard against double-clicks: a second click before the first request
                    // returns would otherwise record the same sale twice.
                    if (this.isProcessing) return;
                    this.isProcessing = true;

                    // One token per checkout — reused if this same sale is retried, so the
                    // server can recognise and ignore a duplicate submission.
                    if (!this.saleToken) {
                        this.saleToken = (crypto.randomUUID ? crypto.randomUUID() : Date.now() + '-' + Math.random().toString(36).slice(2));
                    }

                    try {
                        // If token is stale (419), refresh it first then retry once
                        const csrfToken = () => document.querySelector('meta[name="csrf-token"]').content;
                        const refreshCsrf = async () => {
                            const r = await fetch('/pos/csrf-token');
                            const d = await r.json();
                            document.querySelector('meta[name="csrf-token"]').setAttribute('content', d.token);
                        };

                        const isCharge = this.paymentMethod === 'charge';
                        const payload = {
                            customer_id: this.selectedCustomer || null,
                            cash_register_session_id: this.registerSessionId || null,
                            quotation_id: this.quotationId || null,
                            items: this.cart,
                            total: this.grandTotal,
                            delivery_fee: this.deliveryFee,
                            surcharge: this.surchargeAmount,
                            payment_method: this.paymentMethod,
                            reference_number: (['card','gcash','paymaya'].includes(this.paymentMethod) || (isCharge && this.downPayment > 0 && ['card','gcash','paymaya','bank','check'].includes(this.downPaymentMethod))) ? this.referenceNumber : null,
                            payment_term_days: isCharge ? this.paymentTermDays : null,
                            down_payment: isCharge ? this.downPayment : 0,
                            down_payment_method: isCharge && this.downPayment > 0 ? this.downPaymentMethod : null,
                            cash_received: this.cashReceived,
                            change: this.change,
                            sale_token: this.saleToken
                        };

                        let response = await fetch('/pos/complete-sale', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken()
                            },
                            body: JSON.stringify(payload)
                        });

                        // Token expired mid-session — refresh and retry once
                        if (response.status === 419) {
                            await refreshCsrf();
                            response = await fetch('/pos/complete-sale', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken()
                                },
                                body: JSON.stringify(payload)
                            });
                        }

                        const data = await response.json();

                        if (data.success) {
                            // Update register session totals locally — must mirror what the
                            // backend actually counts: the full total for immediate sales, but
                            // only the down payment (if any) for a "Charge" (credit) sale, since
                            // that's the only cash actually collected at checkout.
                            if (this.registerSessionId) {
                                const collectedNow = isCharge ? this.downPayment : this.grandTotal;
                                const collectedMethod = isCharge ? this.downPaymentMethod : this.paymentMethod;
                                if (collectedNow > 0) {
                                    this.registerTotalSales += collectedNow;
                                    this.registerTotalTransactions += 1;
                                    if (collectedMethod === 'cash') {
                                        this.registerTotalCashSales += collectedNow;
                                    }
                                }
                            }

                            this.lastSaleTotal = this.grandTotal;
                            this.lastSaleId = data.sale_id;
                            this.saleToken = null;
                            this.showPaymentModal = false;
                            this.showSuccessModal = true;
                            this.cart = [];
                            this.selectedCustomer = '';
                            this.quotationId = null;
                            this.paymentMethod = 'cash';
                            this.referenceNumber = '';
                            this.paymentTermDays = 5;
                            this.downPayment = 0;
                            this.downPaymentMethod = 'cash';
                            this.deliveryFee = 0;
                            this.addSurcharge = false;
                            this.cashReceived = 0;
                            this.change = 0;
                        } else {
                            alert('Error processing sale: ' + (data.message || 'Unknown error'));
                        }
                    } catch (error) {
                        alert('Error processing sale: ' + error.message);
                    } finally {
                        this.isProcessing = false;
                    }
                },

                agingBadgeClass(bucket) {
                    return {
                        'Current': 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400',
                        '1-30 Days': 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-400',
                        '31-60 Days': 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-400',
                        '61-90 Days': 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400',
                        'Over 90 Days': 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400',
                    }[bucket] || 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
                },

                get settleTotal() {
                    return Object.values(this.selectedSettleInvoices).reduce((sum, i) => sum + (parseFloat(i.amount) || 0), 0);
                },

                get settleWithholdingTotal() {
                    return Object.values(this.selectedSettleInvoices).reduce((sum, i) => sum + (parseFloat(i.withholding) || 0), 0);
                },

                // EWT is computed on the net-of-VAT amount (balance / 1.12).
                applySettleWithholding(invoice, rate) {
                    const sel = this.selectedSettleInvoices[invoice.id];
                    if (!sel) return;
                    const pct = parseFloat(rate) || 0;
                    sel.rate = rate;
                    sel.withholding = Math.round(invoice.balance / 1.12 * pct) / 100;
                    this.syncSettleCash(invoice);
                },

                syncSettleCash(invoice) {
                    const sel = this.selectedSettleInvoices[invoice.id];
                    if (!sel) return;
                    const withheld = parseFloat(sel.withholding) || 0;
                    sel.amount = Math.max(0, Math.round((invoice.balance - withheld) * 100) / 100);
                },

                openSettleModal() {
                    if (!this.registerOpen) {
                        alert('Please open your register before settling invoices.');
                        return;
                    }
                    this.settleCustomerId = this.selectedCustomer || '';
                    this.settleOutstandingInvoices = [];
                    this.selectedSettleInvoices = {};
                    this.settlePaymentMethod = 'cash';
                    this.settleReferenceNumber = '';
                    this.settleError = '';
                    this.showSettleModal = true;
                    if (this.settleCustomerId) {
                        this.fetchOutstandingInvoices();
                    }
                },

                async fetchOutstandingInvoices() {
                    this.selectedSettleInvoices = {};
                    if (!this.settleCustomerId) {
                        this.settleOutstandingInvoices = [];
                        return;
                    }
                    this.isLoadingOutstanding = true;
                    try {
                        const res = await fetch(`/pos/customers/${this.settleCustomerId}/outstanding-invoices`, {
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            }
                        });
                        const data = await res.json();
                        if (data.success) {
                            this.settleOutstandingInvoices = data.invoices;
                        } else {
                            this.settleError = data.message || 'Failed to load outstanding invoices.';
                        }
                    } catch (error) {
                        this.settleError = 'Error loading invoices: ' + error.message;
                    } finally {
                        this.isLoadingOutstanding = false;
                    }
                },

                toggleSettleInvoice(invoice) {
                    if (this.selectedSettleInvoices[invoice.id]) {
                        delete this.selectedSettleInvoices[invoice.id];
                    } else {
                        this.selectedSettleInvoices[invoice.id] = { amount: invoice.balance, withholding: 0, rate: '' };
                    }
                },

                async submitSettlement() {
                    const payments = Object.entries(this.selectedSettleInvoices).map(([saleId, v]) => ({
                        sale_id: parseInt(saleId),
                        amount: parseFloat(v.amount) || 0,
                        withholding: parseFloat(v.withholding) || 0
                    }));

                    if (payments.length === 0) {
                        this.settleError = 'Select at least one invoice to settle.';
                        return;
                    }
                    if (payments.some(p => p.amount < 0 || p.withholding < 0 || (p.amount + p.withholding) <= 0)) {
                        this.settleError = 'Enter a valid amount for each selected invoice.';
                        return;
                    }

                    this.isSettling = true;
                    this.settleError = '';

                    try {
                        const response = await fetch('/pos/settle-invoices', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                customer_id: this.settleCustomerId,
                                cash_register_session_id: this.registerSessionId,
                                payment_method: this.settlePaymentMethod,
                                reference_number: this.settlePaymentMethod !== 'cash' ? this.settleReferenceNumber : null,
                                payments: payments
                            })
                        });

                        const data = await response.json();

                        if (data.success) {
                            const collected = this.settleTotal;
                            this.registerTotalSales += collected;
                            this.registerTotalTransactions += payments.filter(p => p.amount > 0).length;
                            if (this.settlePaymentMethod === 'cash') {
                                this.registerTotalCashSales += collected;
                            }

                            this.settleResults = data.results;
                            this.printedReceiptIndices = [];
                            this.showSettleModal = false;
                            this.showSettleResultsModal = true;
                        } else {
                            this.settleError = data.message || 'Failed to settle invoices.';
                        }
                    } catch (error) {
                        this.settleError = 'Error settling invoices: ' + error.message;
                    } finally {
                        this.isSettling = false;
                    }
                },

                printNextSettleReceipt() {
                    const idx = this.printedReceiptIndices.length;
                    if (idx < this.settleResults.length) {
                        window.open(this.settleResults[idx].print_url, '_blank');
                        this.printedReceiptIndices.push(idx);
                    }
                },

                async createQuotation() {
                    if (this.cart.length === 0) {
                        this.quotationError = 'Cart is empty';
                        return;
                    }

                    this.isCreatingQuotation = true;
                    this.quotationError = '';

                    try {
                        const response = await fetch('/pos/quotation', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                customer_id: this.selectedCustomer || null,
                                items: this.cart,
                                total: this.total,
                                down_payment: this.quotationDownPayment || 0,
                                notes: this.quotationNotes,
                                valid_days: parseInt(this.quotationValidDays)
                            })
                        });

                        const data = await response.json();

                        if (data.success) {
                            this.lastQuotationNumber = data.quotation_number;
                            this.lastQuotationPrintUrl = data.print_url;
                            this.showQuotationModal = false;
                            this.showQuotationSuccessModal = true;
                            this.cart = [];
                            this.selectedCustomer = '';
                            this.quotationNotes = '';
                            this.quotationValidDays = 30;
                            this.quotationDownPayment = 0;
                        } else {
                            this.quotationError = data.message || 'Failed to create quotation';
                        }
                    } catch (error) {
                        this.quotationError = 'Error creating quotation: ' + error.message;
                    } finally {
                        this.isCreatingQuotation = false;
                    }
                },

                printQuotation() {
                    if (this.lastQuotationPrintUrl) {
                        window.open(this.lastQuotationPrintUrl, '_blank');
                    }
                },

                openCustomItemModal() {
                    this.customItem = {
                        name: '',
                        quantity: 1,
                        unit: 'piece',
                        unit_price: 0,
                        total: 0
                    };
                    this.customItemError = '';
                    this.showCustomItemModal = true;
                },

                calculateCustomItemPrice() {
                    const quantity = parseFloat(this.customItem.quantity) || 0;
                    const unitPrice = parseFloat(this.customItem.unit_price) || 0;
                    this.customItem.total = quantity * unitPrice;
                },

                addCustomItemToCart() {
                    // Validate
                    if (!this.customItem.name.trim()) {
                        this.customItemError = 'Item description is required';
                        return;
                    }
                    if (!this.customItem.quantity || this.customItem.quantity <= 0) {
                        this.customItemError = 'Valid quantity is required';
                        return;
                    }
                    if (!this.customItem.unit_price || this.customItem.unit_price < 0) {
                        this.customItemError = 'Valid unit price is required';
                        return;
                    }

                    // Add to cart with is_manual flag
                    this.cart.push({
                        id: null,
                        is_manual: true,
                        name: this.customItem.name.trim(),
                        price: this.customItem.total,
                        unit_price: parseFloat(this.customItem.unit_price),
                        discount: 0,
                        discountIsFlat: false,
                        unit: this.customItem.unit,
                        quantity: parseFloat(this.customItem.quantity),
                        maxStock: Infinity
                    });

                    // Close modal and reset
                    this.showCustomItemModal = false;
                    this.customItem = {
                        name: '',
                        quantity: 1,
                        unit: 'piece',
                        unit_price: 0,
                        total: 0
                    };
                    this.customItemError = '';
                },

                printReceipt(type) {
                    if (this.lastSaleId) {
                        const printUrl = `/pos/print-receipt/${this.lastSaleId}?type=${type}`;
                        window.open(printUrl, '_blank');
                        this.showSuccessModal = false;
                    }
                },

                async fetchRecentSales() {
                    this.isLoadingRecentSales = true;
                    try {
                        const params = new URLSearchParams();
                        if (this.reprintSearchQuery.trim()) params.set('search', this.reprintSearchQuery.trim());
                        if (this.reprintDateFrom) params.set('date_from', this.reprintDateFrom);
                        if (this.reprintDateTo) params.set('date_to', this.reprintDateTo);

                        const response = await fetch('/pos/recent-sales?' + params.toString(), {
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            }
                        });
                        const data = await response.json();
                        if (data.success) {
                            this.recentSales = data.sales;
                            this.filteredRecentSales = data.sales;
                        }
                    } catch (error) {
                        console.error('Error fetching recent sales:', error);
                    } finally {
                        this.isLoadingRecentSales = false;
                    }
                },

                // Search/date changes go back to the server (debounced) rather than
                // filtering the client-side list, since a search across other dates
                // needs sales that were never fetched into that initial list at all.
                searchRecentSales() {
                    clearTimeout(this.reprintSearchDebounce);
                    this.reprintSearchDebounce = setTimeout(() => this.fetchRecentSales(), 300);
                },

                reprintReceipt(type) {
                    if (this.selectedSaleForReprint) {
                        const printUrl = `/pos/print-receipt/${this.selectedSaleForReprint.id}?type=${type}`;
                        window.open(printUrl, '_blank');
                        this.showReprintTypeModal = false;
                        this.showReprintModal = false;
                    }
                },

                openVoidModal(sale) {
                    this.saleToVoid = sale;
                    this.voidReason = '';
                    this.voidPollTarget = 'sale';
                    this.showVoidModal = true;
                },

                openVoidItemModal(sale, item) {
                    this.itemToVoid = {
                        id: item.id,
                        sale_id: sale.id,
                        quantity: item.quantity,
                        price: item.price,
                        name: item.is_manual ? item.product_description : (item.product ? item.product.name : item.product_description),
                    };
                    this.voidReason = '';
                    this.voidPollTarget = 'item';
                    this.showVoidItemModal = true;
                },

                openVoidPaymentModal(sale, payment) {
                    this.paymentToVoid = {
                        id: payment.id,
                        sale_id: sale.id,
                        amount: parseFloat(payment.amount) || 0,
                        withholding: parseFloat(payment.withholding_amount) || 0,
                        payment_method: payment.payment_method,
                        created_at: payment.created_at,
                    };
                    this.voidReason = '';
                    this.voidPollTarget = 'payment';
                    this.showVoidPaymentModal = true;
                },

                async submitPaymentVoidRequest() {
                    if (!this.paymentToVoid || !this.voidReason.trim() || this.isVoiding) return;

                    this.isVoiding = true;
                    try {
                        const response = await fetch(`/pos/void-request-payment/${this.paymentToVoid.id}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: JSON.stringify({ void_reason: this.voidReason.trim() }),
                        });

                        const data = await response.json();

                        if (data.success) {
                            this.currentVoidRequestId = data.void_request_id;
                            this.showVoidPaymentModal = false;
                            this.showVoidWaitingModal = true;
                            this.startVoidPolling();
                        } else {
                            alert(data.message || 'Failed to submit void request.');
                        }
                    } catch (e) {
                        alert('An error occurred. Please try again.');
                    } finally {
                        this.isVoiding = false;
                    }
                },

                openExchangeItemModal(sale, item) {
                    this.itemToExchange = {
                        id: item.id,
                        sale_id: sale.id,
                        quantity: item.quantity,
                        price: item.price,
                        name: item.is_manual ? item.product_description : (item.product ? item.product.name : item.product_description),
                    };
                    this.exchangeSearchQuery = '';
                    this.exchangeProduct = null;
                    this.exchangeQuantity = 1;
                    this.exchangeUnit = '';
                    this.exchangeUnitPrice = 0;
                    this.exchangeItems = [];
                    this.exchangeReason = '';
                    this.voidPollTarget = 'exchange';
                    this.showExchangeItemModal = true;
                },

                closeExchangeItemModal() {
                    this.showExchangeItemModal = false;
                    this.itemToExchange = null;
                    this.exchangeProduct = null;
                    this.exchangeItems = [];
                    this.exchangeReason = '';
                    this.exchangeSearchQuery = '';
                },

                exchangeProductResults() {
                    const q = this.exchangeSearchQuery.toLowerCase();
                    return this.products
                        .filter(p => !q || p.name.toLowerCase().includes(q))
                        .slice(0, 50);
                },

                selectExchangeProduct(product) {
                    this.exchangeProduct = product;
                    this.exchangeQuantity = 1;
                    this.exchangeUnit = product.unit;
                    this.applyExchangeUnitPrice();
                },

                applyExchangeUnitPrice() {
                    const match = (this.exchangeProduct?.units || []).find(u => u.unit === this.exchangeUnit);
                    this.exchangeUnitPrice = parseFloat(match ? match.price : (this.exchangeProduct?.price || 0));
                },

                // Adds the currently-configured product/qty/unit/price as one more
                // replacement line, then clears the picker so another can be added.
                addExchangeLine() {
                    if (!this.exchangeProduct || !(parseFloat(this.exchangeQuantity) > 0)) return;

                    this.exchangeItems.push({
                        product_id: this.exchangeProduct.id,
                        product_name: this.exchangeProduct.name,
                        quantity: parseFloat(this.exchangeQuantity),
                        unit: this.exchangeUnit,
                        unit_price: parseFloat(this.exchangeUnitPrice) || 0,
                    });

                    this.exchangeProduct = null;
                    this.exchangeSearchQuery = '';
                    this.exchangeQuantity = 1;
                    this.exchangeUnit = '';
                    this.exchangeUnitPrice = 0;
                },

                removeExchangeLine(index) {
                    this.exchangeItems.splice(index, 1);
                },

                exchangeLineTotal(line) {
                    return Math.round((parseFloat(line.unit_price) || 0) * (parseFloat(line.quantity) || 0) * 100) / 100;
                },

                exchangeItemsTotal() {
                    return Math.round(this.exchangeItems.reduce((sum, line) => sum + this.exchangeLineTotal(line), 0) * 100) / 100;
                },

                exchangeDifference() {
                    const outgoing = parseFloat(this.itemToExchange?.price) || 0;
                    return Math.round((this.exchangeItemsTotal() - outgoing) * 100) / 100;
                },

                async submitItemExchangeRequest() {
                    if (!this.itemToExchange || this.exchangeItems.length === 0 || !this.exchangeReason.trim() || this.isExchanging) return;

                    this.isExchanging = true;
                    try {
                        const response = await fetch(`/pos/exchange-request-item/${this.itemToExchange.id}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: JSON.stringify({
                                void_reason: this.exchangeReason.trim(),
                                replacements: this.exchangeItems.map(line => ({
                                    product_id: line.product_id,
                                    quantity: parseFloat(line.quantity),
                                    unit: line.unit,
                                    unit_price: parseFloat(line.unit_price) || 0,
                                })),
                            }),
                        });

                        const data = await response.json();

                        if (data.success) {
                            this.currentVoidRequestId = data.void_request_id;
                            this.showExchangeItemModal = false;
                            this.showVoidWaitingModal = true;
                            this.startVoidPolling();
                        } else {
                            alert(data.message || 'Failed to submit exchange request.');
                        }
                    } catch (e) {
                        alert('An error occurred. Please try again.');
                    } finally {
                        this.isExchanging = false;
                    }
                },

                async submitVoidRequest() {
                    if (!this.saleToVoid || !this.voidReason.trim() || this.isVoiding) return;

                    this.isVoiding = true;
                    try {
                        const response = await fetch(`/pos/void-request/${this.saleToVoid.id}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: JSON.stringify({ void_reason: this.voidReason.trim() }),
                        });

                        const data = await response.json();

                        if (data.success) {
                            this.currentVoidRequestId = data.void_request_id;
                            this.showVoidModal = false;
                            this.showVoidWaitingModal = true;
                            this.startVoidPolling();
                        } else {
                            alert(data.message || 'Failed to submit void request.');
                        }
                    } catch (e) {
                        alert('An error occurred. Please try again.');
                    } finally {
                        this.isVoiding = false;
                    }
                },

                async submitItemVoidRequest() {
                    if (!this.itemToVoid || !this.voidReason.trim() || this.isVoiding) return;

                    this.isVoiding = true;
                    try {
                        const response = await fetch(`/pos/void-request-item/${this.itemToVoid.id}`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: JSON.stringify({ void_reason: this.voidReason.trim() }),
                        });

                        const data = await response.json();

                        if (data.success) {
                            this.currentVoidRequestId = data.void_request_id;
                            this.showVoidItemModal = false;
                            this.showVoidWaitingModal = true;
                            this.startVoidPolling();
                        } else {
                            alert(data.message || 'Failed to submit void request.');
                        }
                    } catch (e) {
                        alert('An error occurred. Please try again.');
                    } finally {
                        this.isVoiding = false;
                    }
                },

                startVoidPolling() {
                    this.voidPollInterval = setInterval(async () => {
                        try {
                            const res = await fetch(`/pos/void-requests/${this.currentVoidRequestId}/status`, {
                                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
                            });
                            const data = await res.json();

                            if (data.status === 'approved') {
                                this.stopVoidPolling();
                                this.showVoidWaitingModal = false;

                                // Manager may have deducted the refund from the customer's
                                // unpaid balance instead of handing back cash.
                                const credited = parseFloat(data.credited_amount || 0);
                                const creditNote = credited > 0
                                    ? ` ₱${credited.toFixed(2)} was deducted from the customer's unpaid balance — do not refund that in cash.`
                                    : '';

                                if (this.voidPollTarget === 'exchange') {
                                    // Refetch rather than patching locally — the server
                                    // decides the sale's new total, payment status, and
                                    // which line items are now active.
                                    const difference = this.exchangeDifference();
                                    const cashBack = Math.max(0, Math.abs(difference) - credited);
                                    this.fetchRecentSales();
                                    this.itemToExchange = null;
                                    this.exchangeProduct = null;
                                    this.exchangeItems = [];
                                    this.exchangeReason = '';
                                    alert(
                                        difference > 0
                                            ? `Exchange approved! Collect ₱${Math.abs(difference).toFixed(2)} from the customer.`
                                            : (difference < 0
                                                ? (cashBack > 0.01
                                                    ? `Exchange approved! Refund ₱${cashBack.toFixed(2)} to the customer.${creditNote}`
                                                    : `Exchange approved!${creditNote}`)
                                                : 'Exchange approved! No price difference.')
                                    );
                                } else if (this.voidPollTarget === 'payment') {
                                    // Mirror what the server took off this session.
                                    const p = this.paymentToVoid;
                                    if (p && p.amount > 0) {
                                        this.registerTotalSales -= p.amount;
                                        this.registerTotalTransactions = Math.max(0, this.registerTotalTransactions - 1);
                                        if (p.payment_method === 'cash') this.registerTotalCashSales -= p.amount;
                                    }
                                    this.fetchRecentSales();
                                    this.paymentToVoid = null;
                                    alert(p && p.payment_method === 'cash' && p.amount > 0
                                        ? `Payment void approved! Return ₱${p.amount.toFixed(2)} to the customer if it was collected.`
                                        : 'Payment void approved! The amount is back on the customer\'s balance.');
                                } else if (this.voidPollTarget === 'item') {
                                    // Simplest way to reflect the item removal, the sale's new
                                    // total, and its updated payment status is to just refetch —
                                    // replicating that math client-side would risk drifting from
                                    // what the server actually computed.
                                    this.fetchRecentSales();
                                    this.itemToVoid = null;
                                    alert('Item void approved! It has been removed from the sale.' + creditNote);
                                } else {
                                    // Mark sale as voided in the local list
                                    const idx = this.recentSales.findIndex(s => s.id === this.saleToVoid?.id);
                                    if (idx !== -1) {
                                        this.recentSales[idx].is_voided = true;
                                        this.recentSales[idx].void_reason = this.voidReason;
                                    }
                                    const voided = this.saleToVoid;
                                    this.searchRecentSales();
                                    this.saleToVoid = null;

                                    // A past sale's money is handed back now, out of this drawer.
                                    const isPast = voided && voided.cash_register_session_id != this.registerSessionId;
                                    const cashBack = isPast ? Math.max(0, parseFloat(voided.amount_paid || 0) - credited) : 0;
                                    alert('Void approved! The transaction has been voided.'
                                        + (cashBack > 0.01 ? ` Refund ₱${cashBack.toFixed(2)} to the customer from your drawer.` : '')
                                        + (isPast ? creditNote : ''));
                                }

                                this.voidReason = '';
                                this.currentVoidRequestId = null;
                            } else if (data.status === 'rejected') {
                                this.stopVoidPolling();
                                this.showVoidWaitingModal = false;
                                this.voidRejectionReason = data.rejection_reason || 'No reason provided.';
                                this.showVoidRejectedModal = true;
                                this.saleToVoid = null;
                                this.itemToVoid = null;
                                this.paymentToVoid = null;
                                this.itemToExchange = null;
                                this.exchangeProduct = null;
                                this.exchangeItems = [];
                                this.currentVoidRequestId = null;
                            }
                        } catch (e) {}
                    }, 3000);
                },

                stopVoidPolling() {
                    if (this.voidPollInterval) {
                        clearInterval(this.voidPollInterval);
                        this.voidPollInterval = null;
                    }
                },

                async cancelVoidRequest() {
                    if (!this.currentVoidRequestId) return;
                    try {
                        await fetch(`/pos/void-requests/${this.currentVoidRequestId}/cancel`, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
                        });
                    } catch (e) {}
                    this.stopVoidPolling();
                    this.showVoidWaitingModal = false;
                    this.currentVoidRequestId = null;
                    this.saleToVoid = null;
                    this.itemToVoid = null;
                    this.paymentToVoid = null;
                    this.itemToExchange = null;
                    this.exchangeProduct = null;
                    this.exchangeItems = [];
                    this.voidReason = '';
                    this.exchangeReason = '';
                },

                // Manager methods
                async fetchPendingVoidCount() {
                    try {
                        const res = await fetch('/pos/void-requests/pending-count', {
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
                        });
                        const data = await res.json();
                        this.pendingVoidCount = data.count || 0;
                    } catch (e) {}
                },

                async openVoidApprovalsPanel() {
                    this.showVoidApprovalsPanel = true;
                    this.isLoadingVoidRequests = true;
                    try {
                        const res = await fetch('/pos/void-requests/pending', {
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
                        });
                        const data = await res.json();
                        // Default to deducting from the customer's balance whenever there is one to deduct from
                        if (data.success) this.pendingVoidRequests = data.requests.map(vr => ({
                            ...vr,
                            refund_mode: vr.refund_amount > 0 && vr.customer_open_balance > 0 ? 'credit' : 'cash',
                        }));
                    } catch (e) {} finally {
                        this.isLoadingVoidRequests = false;
                    }
                },

                async approveVoidRequest(request) {
                    const id = request.id;
                    try {
                        const res = await fetch(`/pos/void-requests/${id}/approve`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                            body: JSON.stringify({ refund_mode: request.refund_mode || 'cash' }),
                        });
                        const data = await res.json();
                        if (data.success) {
                            if (data.message && (request.refund_mode === 'credit' || request.is_past_sale)) alert(data.message);
                            this.pendingVoidRequests = this.pendingVoidRequests.filter(vr => vr.id !== id);
                            this.pendingVoidCount = Math.max(0, this.pendingVoidCount - 1);
                            // Refresh the recent sales list if it is loaded
                            if (this.recentSales.length > 0) this.fetchRecentSales();
                        } else {
                            alert(data.message || 'Failed to approve.');
                        }
                    } catch (e) { alert('An error occurred.'); }
                },

                openRejectVoidModal(vr) {
                    this.voidRequestToReject = vr;
                    this.rejectVoidReason = '';
                    this.showRejectVoidModal = true;
                },

                async confirmRejectVoid() {
                    if (!this.rejectVoidReason.trim() || !this.voidRequestToReject) return;
                    try {
                        const res = await fetch(`/pos/void-requests/${this.voidRequestToReject.id}/reject`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                            body: JSON.stringify({ rejection_reason: this.rejectVoidReason.trim() }),
                        });
                        const data = await res.json();
                        if (data.success) {
                            this.pendingVoidRequests = this.pendingVoidRequests.filter(vr => vr.id !== this.voidRequestToReject.id);
                            this.pendingVoidCount = Math.max(0, this.pendingVoidCount - 1);
                            this.showRejectVoidModal = false;
                            this.rejectVoidReason = '';
                            this.voidRequestToReject = null;
                        } else {
                            alert(data.message || 'Failed to reject.');
                        }
                    } catch (e) { alert('An error occurred.'); }
                },

                get subtotal() {
                    return this.cart.reduce((sum, item) => sum + (item.unit_price * item.quantity), 0);
                },

                get discountAmount() {
                    return this.cart.reduce((sum, item) => sum + this.itemDiscountAmount(item), 0);
                },

                get tax() {
                    return (this.subtotal - this.discountAmount) * 0; // 0% tax, adjust as needed
                },

                get total() {
                    return this.subtotal - this.discountAmount + this.tax;
                },

                // 5% surcharge on items + delivery: automatic for card, optional otherwise.
                get surchargeAmount() {
                    if (this.paymentMethod !== 'card' && !this.addSurcharge) return 0;
                    const base = this.total + (parseFloat(this.deliveryFee) || 0);
                    return Math.round(base * 0.05 * 100) / 100;
                },

                get grandTotal() {
                    return this.total + (parseFloat(this.deliveryFee) || 0) + this.surchargeAmount;
                }
            }
        }
    </script>

    <style>
        [x-cloak] { display: none !important; }
    </style>
</body>
</html>
