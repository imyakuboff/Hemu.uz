<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Eski SQLite sxemasidan (src/db.js) avtomatik olingan. Jadval va ustun nomlari o'zgarmagan,
// shuning uchun frontend va API javoblari bir xil qoladi.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id('id');
            $t->string('phone', 191);
            $t->text('name')->nullable();
            $t->string('email', 191)->nullable();
            $t->string('role', 191)->default('user');
            $t->string('lang', 191)->default('uz');
            $t->string('country', 191)->default('UZ');
            $t->string('currency', 191)->nullable();
            $t->text('avatar')->nullable();
            $t->bigInteger('notify_messages')->default(1);
            $t->bigInteger('notify_orders')->default(1);
            $t->bigInteger('notify_prices')->default(1);
            $t->bigInteger('notify_news')->default(0);
            $t->bigInteger('blocked')->default(0);
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('last_seen_at', 191)->nullable();
            $t->string('city', 191)->nullable();
            $t->text('position')->nullable();
            $t->string('email_verified_at', 191)->nullable();
            $t->text('badge_until')->nullable();
            $t->string('username', 191)->nullable();
            $t->text('auto_reply')->nullable();
            $t->bigInteger('auto_reply_on')->default(0);
            $t->bigInteger('notify_telegram')->default(1);
            $t->string('account_type', 191)->default('client');
            $t->text('password_hash')->nullable();
            $t->string('password_set_at', 191)->nullable();
            $t->double('balance_usd')->default(0);
            $t->text('blocked_reason')->nullable();
            $t->text('admin_note')->nullable();
            $t->unique(['username'], 'users_ux_users_username');
            $t->unique(['phone'], 'users_sqlite_autoindex_users_1');
        });

        Schema::create('otp_codes', function (Blueprint $t) {
            $t->string('phone', 191)->nullable();
            $t->text('code_hash');
            $t->bigInteger('expires_at');
            $t->bigInteger('attempts')->default(0);
            $t->bigInteger('sent_at');
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->string('token_hash', 191);
            $t->text('device')->nullable();
            $t->text('ip')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('last_used_at', 191)->default('datetime(\'now\')');
            $t->string('expires_at', 191);
            $t->unique(['token_hash'], 'sessions_sqlite_autoindex_sessions_1');
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('owner_id');
            $t->text('name');
            $t->text('tin')->nullable();
            $t->text('activity')->nullable();
            $t->text('about')->nullable();
            $t->string('country', 191);
            $t->string('region', 191)->nullable();
            $t->string('city', 191)->nullable();
            $t->text('address')->nullable();
            $t->string('phone', 191)->nullable();
            $t->string('email', 191)->nullable();
            $t->text('website')->nullable();
            $t->text('work_hours')->nullable();
            $t->text('logo')->nullable();
            $t->text('verification')->nullable();
            $t->string('verified_at', 191)->nullable();
            $t->double('rating_avg')->default(0);
            $t->bigInteger('rating_count')->default(0);
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->text('reg_number')->nullable();
            $t->text('activities')->nullable();
            $t->text('cover')->nullable();
            $t->text('legal_form')->nullable();
            $t->text('reg_date')->nullable();
            $t->text('kpp')->nullable();
            $t->string('activity_code', 191)->nullable();
            $t->text('director')->nullable();
            $t->text('legal_address')->nullable();
            $t->text('bank_name')->nullable();
            $t->string('bank_code', 191)->nullable();
            $t->text('bank_account')->nullable();
            $t->text('corr_account')->nullable();
            $t->text('vat')->nullable();
            $t->text('reject_reason')->nullable();
            $t->bigInteger('blocked')->default(0);
            $t->text('store_until')->nullable();
            $t->string('store_slug', 191)->nullable();
            $t->text('store_tagline')->nullable();
            $t->text('store_color')->nullable();
            $t->text('store_pinned')->nullable();
            $t->unique(['store_slug'], 'companies_ux_companies_store_slug');
            $t->unique(['owner_id'], 'companies_sqlite_autoindex_companies_1');
        });

        Schema::create('company_documents', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('company_id');
            $t->text('path');
            $t->text('original_name')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('doc_type', 191)->default('reg_cert');
            $t->bigInteger('size')->nullable();
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id('id');
            $t->string('slug', 191);
            $t->bigInteger('parent_id')->nullable();
            $t->string('kind', 191);
            $t->text('icon')->nullable();
            $t->bigInteger('sort')->default(0);
            $t->text('names');
            $t->unique(['slug'], 'categories_sqlite_autoindex_categories_1');
        });

        Schema::create('listings', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->bigInteger('company_id')->nullable();
            $t->string('deal_type', 191);
            $t->string('kind', 191);
            $t->bigInteger('category_id');
            $t->bigInteger('subcategory_id')->nullable();
            $t->text('title');
            $t->text('description')->nullable();
            $t->double('price')->nullable();
            $t->string('currency', 191);
            $t->double('price_usd')->nullable();
            $t->text('price_unit')->nullable();
            $t->bigInteger('price_from')->default(0);
            $t->bigInteger('negotiable')->default(0);
            $t->double('vat_rate')->nullable();
            $t->bigInteger('leasing')->default(0);
            $t->text('condition')->nullable();
            $t->text('brand')->nullable();
            $t->text('model')->nullable();
            $t->bigInteger('year')->nullable();
            $t->bigInteger('hours')->nullable();
            $t->bigInteger('mileage_km')->nullable();
            $t->bigInteger('power_hp')->nullable();
            $t->bigInteger('weight_kg')->nullable();
            $t->double('capacity_t')->nullable();
            $t->text('drive')->nullable();
            $t->text('part_number')->nullable();
            $t->text('manufacturer')->nullable();
            $t->bigInteger('warranty_months')->nullable();
            $t->text('analogs')->nullable();
            $t->text('compatibility')->nullable();
            $t->text('compatibility_note')->nullable();
            $t->bigInteger('stock_qty')->nullable();
            $t->text('attrs')->nullable();
            $t->text('delivery')->nullable();
            $t->text('docs')->nullable();
            $t->bigInteger('with_operator')->default(0);
            $t->text('min_order')->nullable();
            $t->string('country', 191);
            $t->string('region', 191)->nullable();
            $t->string('city', 191)->nullable();
            $t->text('address')->nullable();
            $t->text('location_note')->nullable();
            $t->double('lat')->nullable();
            $t->double('lng')->nullable();
            $t->text('contact_name')->nullable();
            $t->string('contact_phone', 191)->nullable();
            $t->string('contact_email', 191)->nullable();
            $t->bigInteger('accept_messages')->default(1);
            $t->string('status', 191)->default('draft');
            $t->text('reject_reason')->nullable();
            $t->bigInteger('views')->default(0);
            $t->text('search_text')->nullable();
            $t->string('published_at', 191)->nullable();
            $t->string('bumped_at', 191)->nullable();
            $t->string('expires_at', 191)->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('updated_at', 191)->default('datetime(\'now\')');
            $t->text('promoted_until')->nullable();
            $t->text('rent_terms')->nullable();
            $t->text('tier')->nullable();
            $t->text('tier_until')->nullable();
            $t->bigInteger('share_count')->default(0);
            $t->text('share_until')->nullable();
            $t->string('external_id', 191)->nullable();
            $t->bigInteger('feed_id')->nullable();
            $t->bigInteger('feed_archived')->default(0);
            $t->text('highlighted_until')->nullable();
            $t->text('serial_number')->nullable();
            $t->string('deleted_at', 191)->nullable();
            $t->text('grade')->nullable();
            $t->text('size_text')->nullable();
            $t->text('pack')->nullable();
            $t->bigInteger('demo')->default(0);
            $t->index(['user_id', 'external_id'], 'listings_ix_listings_external');
            $t->index(['user_id', 'status'], 'listings_ix_listings_user');
            $t->index(['country', 'region', 'status'], 'listings_ix_listings_geo');
            $t->index(['category_id', 'subcategory_id', 'status'], 'listings_ix_listings_cat');
            $t->index(['status', 'bumped_at'], 'listings_ix_listings_status');
        });

        Schema::create('listing_photos', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id');
            $t->text('path');
            $t->bigInteger('sort')->default(0);
            $t->index(['listing_id', 'sort'], 'listing_photos_ix_photos_listing');
        });

        Schema::create('listing_stats', function (Blueprint $t) {
            $t->bigInteger('listing_id');
            $t->string('day', 191);
            $t->bigInteger('views')->default(0);
            $t->bigInteger('phone_reveals')->default(0);
            $t->bigInteger('favorites')->default(0);
            $t->primary(['listing_id', 'day']);
        });

        Schema::create('listing_view_log', function (Blueprint $t) {
            $t->bigInteger('listing_id');
            $t->string('viewer', 191);
            $t->string('day', 191);
            $t->primary(['listing_id', 'viewer', 'day']);
        });

        Schema::create('favorites', function (Blueprint $t) {
            $t->bigInteger('user_id');
            $t->bigInteger('listing_id');
            $t->double('price_at_save')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->primary(['user_id', 'listing_id']);
        });

        Schema::create('saved_searches', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->text('title');
            $t->text('query');
            $t->bigInteger('notify')->default(1);
            $t->bigInteger('new_count')->default(0);
            $t->string('last_viewed_at', 191)->default('datetime(\'now\')');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['user_id'], 'saved_searches_ix_saved_user');
        });

        Schema::create('requests', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->text('want');
            $t->string('deal_type', 191)->nullable();
            $t->bigInteger('category_id');
            $t->bigInteger('subcategory_id')->nullable();
            $t->text('title');
            $t->text('description');
            $t->text('condition')->nullable();
            $t->text('quantity')->nullable();
            $t->double('budget_min')->nullable();
            $t->double('budget_max')->nullable();
            $t->string('currency', 191)->nullable();
            $t->string('country', 191);
            $t->string('region', 191)->nullable();
            $t->string('city', 191)->nullable();
            $t->text('needed_by')->nullable();
            $t->text('contact_name')->nullable();
            $t->string('contact_phone', 191)->nullable();
            $t->string('status', 191)->default('open');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->bigInteger('needs_delivery')->default(0);
            $t->string('contact_email', 191)->nullable();
            $t->text('company_name')->nullable();
            $t->text('attachment')->nullable();
            $t->bigInteger('accept_messages')->default(1);
            $t->string('expires_at', 191)->nullable();
            $t->index(['status', 'category_id', 'subcategory_id', 'country'], 'requests_ix_requests_cat');
        });

        Schema::create('request_offers', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('request_id');
            $t->bigInteger('seller_id');
            $t->bigInteger('listing_id')->nullable();
            $t->double('price')->nullable();
            $t->string('currency', 191)->nullable();
            $t->text('message');
            $t->string('status', 191)->default('pending');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->unique(['request_id', 'seller_id'], 'request_offers_sqlite_autoindex_request_offers_1');
        });

        Schema::create('phone_reveal_log', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id');
            $t->bigInteger('seller_id');
            $t->bigInteger('buyer_id');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['listing_id', 'buyer_id'], 'phone_reveal_log_ix_reveal_listing');
            $t->index(['seller_id', 'created_at'], 'phone_reveal_log_ix_reveal_seller');
        });

        Schema::create('crm_contacts', function (Blueprint $t) {
            $t->bigInteger('seller_id');
            $t->bigInteger('buyer_id');
            $t->text('stage')->nullable();
            $t->text('note')->nullable();
            $t->text('remind_on')->nullable();
            $t->string('updated_at', 191)->default('datetime(\'now\')');
            $t->primary(['seller_id', 'buyer_id']);
        });

        Schema::create('leads', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id');
            $t->bigInteger('seller_id');
            $t->bigInteger('buyer_id');
            $t->string('kind', 191)->default('general');
            $t->text('message')->nullable();
            $t->string('preferred_at', 191)->nullable();
            $t->double('amount')->nullable();
            $t->string('currency', 191)->nullable();
            $t->string('status', 191)->default('new');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['seller_id', 'status'], 'leads_ix_leads_seller');
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id('id');
            $t->string('number', 191)->nullable();
            $t->bigInteger('listing_id')->nullable();
            $t->bigInteger('buyer_id');
            $t->bigInteger('seller_id');
            $t->text('title');
            $t->bigInteger('qty');
            $t->double('unit_price');
            $t->string('currency', 191);
            $t->string('delivery_method', 191);
            $t->text('delivery_address')->nullable();
            $t->double('delivery_cost')->default(0);
            $t->double('total');
            $t->text('carrier')->nullable();
            $t->text('tracking')->nullable();
            $t->text('eta')->nullable();
            $t->text('note')->nullable();
            $t->string('status', 191)->default('new');
            $t->text('cancel_reason')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('updated_at', 191)->default('datetime(\'now\')');
            $t->bigInteger('escrow')->default(0);
            $t->string('escrow_status', 191)->nullable();
            $t->double('escrow_fee')->default(0);
            $t->bigInteger('payment_id')->nullable();
            $t->index(['seller_id', 'status'], 'orders_ix_orders_seller');
            $t->index(['buyer_id', 'status'], 'orders_ix_orders_buyer');
            $t->unique(['number'], 'orders_sqlite_autoindex_orders_1');
        });

        Schema::create('order_events', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('order_id');
            $t->string('status', 191);
            $t->bigInteger('actor_id')->nullable();
            $t->text('note')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('conversations', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id')->nullable();
            $t->bigInteger('buyer_id');
            $t->bigInteger('seller_id');
            $t->string('last_message_at', 191)->default('datetime(\'now\')');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->bigInteger('auto_replied')->default(0);
            $t->text('context')->nullable();
            $t->index(['buyer_id', 'last_message_at'], 'conversations_ix_conv_buyer');
            $t->index(['seller_id', 'last_message_at'], 'conversations_ix_conv_seller');
            $t->unique(['listing_id', 'buyer_id', 'seller_id'], 'conversations_sqlite_autoindex_conversations_1');
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('conversation_id');
            $t->bigInteger('sender_id');
            $t->text('body')->nullable();
            $t->text('attachment')->nullable();
            $t->string('read_at', 191)->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->text('attachment_name')->nullable();
            $t->bigInteger('attachment_size')->nullable();
            $t->index(['conversation_id', 'id'], 'messages_ix_messages_conv');
        });

        Schema::create('reviews', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('seller_id');
            $t->bigInteger('company_id')->nullable();
            $t->bigInteger('author_id');
            $t->bigInteger('order_id')->nullable();
            $t->bigInteger('rating');
            $t->text('text')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['seller_id', 'created_at'], 'reviews_ix_reviews_seller');
            $t->unique(['order_id'], 'reviews_sqlite_autoindex_reviews_1');
        });

        Schema::create('otp_sends', function (Blueprint $t) {
            $t->string('phone', 191);
            $t->text('ip')->nullable();
            $t->bigInteger('at');
            $t->index(['at'], 'otp_sends_ix_otp_sends_at');
        });

        Schema::create('reminders_sent', function (Blueprint $t) {
            $t->string('kind', 191);
            $t->bigInteger('ref_id');
            $t->string('until', 191);
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->primary(['kind', 'ref_id', 'until']);
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->string('type', 191);
            $t->text('params')->nullable();
            $t->text('link')->nullable();
            $t->string('read_at', 191)->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['user_id', 'id'], 'notifications_ix_notifications_user');
        });

        Schema::create('currency_rates', function (Blueprint $t) {
            $t->string('code', 191)->nullable();
            $t->double('per_usd');
            $t->string('updated_at', 191)->default('datetime(\'now\')');
            $t->string('source', 191)->nullable();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->text('purpose');
            $t->bigInteger('ref_id')->nullable();
            $t->text('meta')->nullable();
            $t->double('amount');
            $t->string('currency', 191);
            $t->text('provider');
            $t->string('status', 191)->default('pending');
            $t->text('provider_tx')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('paid_at', 191)->nullable();
            $t->index(['user_id', 'id'], 'payments_ix_payments_user');
        });

        Schema::create('payme_transactions', function (Blueprint $t) {
            $t->string('id', 191)->nullable();
            $t->bigInteger('payment_id');
            $t->bigInteger('amount');
            $t->bigInteger('state');
            $t->bigInteger('create_time');
            $t->bigInteger('perform_time')->default(0);
            $t->bigInteger('cancel_time')->default(0);
            $t->bigInteger('reason')->nullable();
        });

        Schema::create('promotions', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id');
            $t->text('package');
            $t->bigInteger('payment_id')->nullable();
            $t->string('starts_at', 191)->default('datetime(\'now\')');
            $t->string('ends_at', 191);
        });

        Schema::create('user_plans', function (Blueprint $t) {
            $t->id('user_id');
            $t->string('plan', 191);
            $t->text('until');
            $t->bigInteger('top_credits')->default(0);
        });

        Schema::create('disputes', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('order_id');
            $t->bigInteger('opened_by');
            $t->text('reason');
            $t->string('status', 191)->default('open');
            $t->text('resolution')->nullable();
            $t->text('admin_note')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('resolved_at', 191)->nullable();
        });

        Schema::create('inspections', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id');
            $t->bigInteger('buyer_id');
            $t->string('status', 191)->default('unpaid');
            $t->double('price');
            $t->string('currency', 191);
            $t->bigInteger('payment_id')->nullable();
            $t->text('note')->nullable();
            $t->text('inspector')->nullable();
            $t->string('scheduled_at', 191)->nullable();
            $t->text('report')->nullable();
            $t->text('report_files')->nullable();
            $t->text('verdict')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('reports', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id')->nullable();
            $t->bigInteger('reporter_id');
            $t->text('reason');
            $t->text('comment')->nullable();
            $t->string('status', 191)->default('open');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->unique(['listing_id', 'reporter_id'], 'reports_sqlite_autoindex_reports_1');
        });

        Schema::create('serial_blacklist', function (Blueprint $t) {
            $t->string('serial', 191)->nullable();
            $t->text('note')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('bookings', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id');
            $t->bigInteger('renter_id');
            $t->bigInteger('seller_id');
            $t->string('start_date', 191);
            $t->text('end_date');
            $t->bigInteger('hours_per_day')->nullable();
            $t->double('total')->nullable();
            $t->string('currency', 191)->nullable();
            $t->text('note')->nullable();
            $t->string('status', 191)->default('pending');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['listing_id', 'status', 'start_date'], 'bookings_ix_bookings_listing');
        });

        Schema::create('listing_blocked_dates', function (Blueprint $t) {
            $t->bigInteger('listing_id');
            $t->string('day', 191);
            $t->primary(['listing_id', 'day']);
        });

        Schema::create('telegram_links', function (Blueprint $t) {
            $t->id('user_id');
            $t->string('chat_id', 191);
            $t->text('username')->nullable();
            $t->string('linked_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('telegram_codes', function (Blueprint $t) {
            $t->string('code', 191)->nullable();
            $t->bigInteger('user_id');
            $t->bigInteger('expires_at');
        });

        Schema::create('price_history', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('listing_id');
            $t->double('price');
            $t->string('currency', 191);
            $t->string('changed_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('message_templates', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->text('text');
        });

        Schema::create('specialists', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->string('kind', 191);
            $t->text('headline');
            $t->text('about')->nullable();
            $t->bigInteger('experience_years')->nullable();
            $t->text('skills')->nullable();
            $t->text('license')->nullable();
            $t->text('brands')->nullable();
            $t->string('country', 191);
            $t->string('region', 191)->nullable();
            $t->string('city', 191)->nullable();
            $t->double('rate')->nullable();
            $t->string('currency', 191)->nullable();
            $t->text('rate_unit')->nullable();
            $t->bigInteger('mobile')->default(0);
            $t->bigInteger('available')->default(1);
            $t->string('status', 191)->default('active');
            $t->bigInteger('views')->default(0);
            $t->text('search_text')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('updated_at', 191)->default('datetime(\'now\')');
            $t->bigInteger('demo')->default(0);
            $t->string('slug', 191)->nullable();
            $t->index(['kind', 'status', 'country'], 'specialists_ix_spec_kind');
            $t->unique(['user_id'], 'specialists_sqlite_autoindex_specialists_1');
        });

        Schema::create('jobs', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->bigInteger('company_id')->nullable();
            $t->string('kind', 191);
            $t->text('title');
            $t->text('description');
            $t->text('requirements')->nullable();
            $t->double('salary_min')->nullable();
            $t->double('salary_max')->nullable();
            $t->string('currency', 191)->nullable();
            $t->text('salary_unit')->nullable();
            $t->text('schedule')->nullable();
            $t->string('country', 191);
            $t->string('region', 191)->nullable();
            $t->string('city', 191)->nullable();
            $t->string('status', 191)->default('open');
            $t->text('search_text')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('expires_at', 191)->nullable();
            $t->index(['kind', 'status', 'country'], 'jobs_ix_jobs_kind');
        });

        Schema::create('logistics', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->bigInteger('company_id')->nullable();
            $t->string('kind', 191);
            $t->text('title');
            $t->text('description')->nullable();
            $t->string('from_country', 191);
            $t->string('from_city', 191);
            $t->string('to_country', 191)->nullable();
            $t->string('to_city', 191)->nullable();
            $t->string('cargo_type', 191)->nullable();
            $t->string('vehicle_type', 191)->nullable();
            $t->double('weight_t')->nullable();
            $t->double('volume_m3')->nullable();
            $t->text('ready_date')->nullable();
            $t->double('price')->nullable();
            $t->string('currency', 191)->nullable();
            $t->text('price_unit')->nullable();
            $t->string('status', 191)->default('open');
            $t->text('search_text')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('expires_at', 191)->nullable();
        });

        Schema::create('company_branches', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('company_id');
            $t->text('name');
            $t->string('country', 191);
            $t->string('region', 191)->nullable();
            $t->string('city', 191)->nullable();
            $t->text('address')->nullable();
            $t->string('phone', 191)->nullable();
            $t->text('work_hours')->nullable();
            $t->double('lat')->nullable();
            $t->double('lng')->nullable();
        });

        Schema::create('company_members', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('company_id');
            $t->string('phone', 191);
            $t->text('name')->nullable();
            $t->string('role', 191)->default('manager');
            $t->bigInteger('user_id')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->unique(['company_id', 'phone'], 'company_members_sqlite_autoindex_company_members_1');
        });

        Schema::create('company_follows', function (Blueprint $t) {
            $t->bigInteger('user_id');
            $t->bigInteger('company_id');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->primary(['user_id', 'company_id']);
            $t->index(['company_id'], 'company_follows_ix_follows_company');
        });

        Schema::create('user_interests', function (Blueprint $t) {
            $t->bigInteger('user_id');
            $t->bigInteger('category_id');
            $t->primary(['user_id', 'category_id']);
            $t->index(['category_id'], 'user_interests_ix_interests_cat');
        });

        Schema::create('search_log', function (Blueprint $t) {
            $t->string('q', 191)->nullable();
            $t->text('display');
            $t->bigInteger('n')->default(1);
            $t->bigInteger('results')->default(0);
            $t->string('last_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('urgent_calls', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->bigInteger('category_id')->nullable();
            $t->bigInteger('subcategory_id')->nullable();
            $t->text('what')->nullable();
            $t->string('country', 191);
            $t->string('region', 191)->nullable();
            $t->double('lat')->nullable();
            $t->double('lng')->nullable();
            $t->text('address')->nullable();
            $t->bigInteger('hours');
            $t->text('start_text')->nullable();
            $t->text('note')->nullable();
            $t->string('status', 191)->default('open');
            $t->bigInteger('taken_by')->nullable();
            $t->bigInteger('listing_id')->nullable();
            $t->string('taken_at', 191)->nullable();
            $t->string('expires_at', 191)->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['user_id', 'status'], 'urgent_calls_ix_urgent_user');
        });

        Schema::create('urgent_targets', function (Blueprint $t) {
            $t->bigInteger('call_id');
            $t->bigInteger('user_id');
            $t->bigInteger('listing_id')->nullable();
            $t->bigInteger('distance_km')->nullable();
            $t->bigInteger('picked')->default(0);
            $t->primary(['call_id', 'user_id']);
            $t->index(['user_id'], 'urgent_targets_ix_urgent_targets_user');
        });

        Schema::create('listing_feeds', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->text('url');
            $t->bigInteger('active')->default(1);
            $t->string('last_run_at', 191)->nullable();
            $t->string('last_status', 191)->nullable();
            $t->text('last_error')->nullable();
            $t->text('stats')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->unique(['user_id'], 'listing_feeds_sqlite_autoindex_listing_feeds_1');
        });

        Schema::create('listing_share_visits', function (Blueprint $t) {
            $t->bigInteger('listing_id');
            $t->string('visitor', 191);
            $t->text('channel')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->primary(['listing_id', 'visitor']);
            $t->index(['listing_id', 'created_at'], 'listing_share_visits_ix_share_visits_time');
        });

        Schema::create('listing_view_sources', function (Blueprint $t) {
            $t->bigInteger('listing_id');
            $t->string('day', 191);
            $t->string('source', 191);
            $t->bigInteger('n')->default(0);
            $t->primary(['listing_id', 'day', 'source']);
        });

        Schema::create('wallet_tx', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->double('amount_usd');
            $t->double('balance_after');
            $t->string('kind', 191);
            $t->text('note')->nullable();
            $t->bigInteger('payment_id')->nullable();
            $t->bigInteger('admin_id')->nullable();
            $t->double('amount')->nullable();
            $t->string('currency', 191)->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['user_id', 'id'], 'wallet_tx_ix_wallet_user');
        });

        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->string('endpoint', 191);
            $t->text('p256dh');
            $t->text('auth');
            $t->text('user_agent')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->unique(['endpoint'], 'push_subscriptions_sqlite_autoindex_push_subscriptions_1');
        });

        Schema::create('broadcasts', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('admin_id')->nullable();
            $t->text('title');
            $t->text('body');
            $t->text('link')->nullable();
            $t->text('audience')->nullable();
            $t->text('channels')->nullable();
            $t->bigInteger('recipients')->default(0);
            $t->bigInteger('push_sent')->default(0);
            $t->bigInteger('telegram_sent')->default(0);
            $t->string('created_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('admin_log', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('admin_id')->nullable();
            $t->text('action');
            $t->string('target_type', 191)->nullable();
            $t->bigInteger('target_id')->nullable();
            $t->text('details')->nullable();
            $t->text('ip')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['id'], 'admin_log_ix_admin_log');
        });

        Schema::create('staff_login_failures', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->text('ip')->nullable();
            $t->bigInteger('at');
            $t->index(['user_id', 'at'], 'staff_login_failures_ix_staff_fail');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 191)->nullable();
            $t->text('value');
            $t->string('updated_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('freight', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->bigInteger('company_id')->nullable();
            $t->string('kind', 191);
            $t->string('from_country', 191);
            $t->string('from_city', 191);
            $t->string('to_country', 191)->nullable();
            $t->string('to_city', 191)->nullable();
            $t->text('date_from')->nullable();
            $t->text('date_to')->nullable();
            $t->text('cargo')->nullable();
            $t->text('body_types')->nullable();
            $t->text('loading')->nullable();
            $t->double('weight_t')->nullable();
            $t->double('volume_m3')->nullable();
            $t->double('length_m')->nullable();
            $t->bigInteger('trucks_count')->default(1);
            $t->bigInteger('adr')->default(0);
            $t->bigInteger('tir')->default(0);
            $t->bigInteger('cmr')->default(0);
            $t->bigInteger('distance_km')->nullable();
            $t->double('price')->nullable();
            $t->string('currency', 191)->nullable();
            $t->text('price_unit')->nullable();
            $t->text('payment')->nullable();
            $t->text('note')->nullable();
            $t->string('status', 191)->default('open');
            $t->bigInteger('views')->default(0);
            $t->bigInteger('contacts')->default(0);
            $t->text('search_text')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->string('bumped_at', 191)->default('datetime(\'now\')');
            $t->string('expires_at', 191)->nullable();
            $t->index(['status', 'kind', 'bumped_at'], 'freight_ix_freight_open');
        });

        Schema::create('freight_alerts', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id');
            $t->string('kind', 191);
            $t->string('from_country', 191)->nullable();
            $t->string('from_city', 191)->nullable();
            $t->string('to_country', 191)->nullable();
            $t->string('to_city', 191)->nullable();
            $t->text('body')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id('id');
            $t->bigInteger('user_id')->nullable();
            $t->text('name')->nullable();
            $t->string('phone', 191)->nullable();
            $t->text('topic')->nullable();
            $t->text('message');
            $t->string('status', 191)->default('new');
            $t->text('reply')->nullable();
            $t->bigInteger('replied_by')->nullable();
            $t->string('replied_at', 191)->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->index(['status', 'id'], 'support_tickets_ix_support_status');
        });

        Schema::create('banner_stats', function (Blueprint $t) {
            $t->string('uid', 191);
            $t->string('day', 191);
            $t->bigInteger('views')->default(0);
            $t->bigInteger('clicks')->default(0);
            $t->primary(['uid', 'day']);
        });

        Schema::create('sms_log', function (Blueprint $t) {
            $t->id('id');
            $t->string('phone', 191);
            $t->text('provider');
            $t->bigInteger('ok');
            $t->text('error')->nullable();
            $t->string('created_at', 191)->default('datetime(\'now\')');
        });

        Schema::create('promos', function (Blueprint $t) {
            $t->id('id');
            $t->string('slug', 191);
            $t->text('names');
            $t->text('subtitles')->nullable();
            $t->text('emoji')->nullable();
            $t->text('theme')->nullable();
            $t->text('categories')->nullable();
            $t->bigInteger('max_discount')->default(20);
            $t->text('start_md')->nullable();
            $t->text('end_md')->nullable();
            $t->bigInteger('active')->default(1);
            $t->bigInteger('sort')->default(0);
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->bigInteger('owner_user_id')->nullable();
            $t->bigInteger('company_id')->nullable();
            $t->string('status', 191)->default('active');
            $t->text('starts_on')->nullable();
            $t->text('ends_on')->nullable();
            $t->text('reject_reason')->nullable();
            $t->unique(['slug'], 'promos_sqlite_autoindex_promos_1');
        });

        Schema::create('promo_listings', function (Blueprint $t) {
            $t->bigInteger('promo_id');
            $t->bigInteger('listing_id');
            $t->bigInteger('discount_pct');
            $t->string('created_at', 191)->default('datetime(\'now\')');
            $t->primary(['promo_id', 'listing_id']);
            $t->index(['listing_id'], 'promo_listings_ix_promo_listings_listing');
        });

        Schema::create('listings_fts', function (Blueprint $t) {
            $t->text('search_text')->nullable();
        });

        Schema::create('listings_fts_data', function (Blueprint $t) {
            $t->id('id');
            $t->binary('block')->nullable();
        });

        Schema::create('listings_fts_idx', function (Blueprint $t) {
            $t->string('segid', 191);
            $t->string('term', 191);
            $t->text('pgno')->nullable();
            $t->primary(['segid', 'term']);
        });

        Schema::create('listings_fts_docsize', function (Blueprint $t) {
            $t->id('id');
            $t->binary('sz')->nullable();
        });

        Schema::create('listings_fts_config', function (Blueprint $t) {
            $t->string('k', 191);
            $t->text('v')->nullable();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('listings_fts_config');
        Schema::dropIfExists('listings_fts_docsize');
        Schema::dropIfExists('listings_fts_idx');
        Schema::dropIfExists('listings_fts_data');
        Schema::dropIfExists('listings_fts');
        Schema::dropIfExists('promo_listings');
        Schema::dropIfExists('promos');
        Schema::dropIfExists('sms_log');
        Schema::dropIfExists('banner_stats');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('freight_alerts');
        Schema::dropIfExists('freight');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('staff_login_failures');
        Schema::dropIfExists('admin_log');
        Schema::dropIfExists('broadcasts');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('wallet_tx');
        Schema::dropIfExists('listing_view_sources');
        Schema::dropIfExists('listing_share_visits');
        Schema::dropIfExists('listing_feeds');
        Schema::dropIfExists('urgent_targets');
        Schema::dropIfExists('urgent_calls');
        Schema::dropIfExists('search_log');
        Schema::dropIfExists('user_interests');
        Schema::dropIfExists('company_follows');
        Schema::dropIfExists('company_members');
        Schema::dropIfExists('company_branches');
        Schema::dropIfExists('logistics');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('specialists');
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('price_history');
        Schema::dropIfExists('telegram_codes');
        Schema::dropIfExists('telegram_links');
        Schema::dropIfExists('listing_blocked_dates');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('serial_blacklist');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('inspections');
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('user_plans');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('payme_transactions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('currency_rates');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('reminders_sent');
        Schema::dropIfExists('otp_sends');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('crm_contacts');
        Schema::dropIfExists('phone_reveal_log');
        Schema::dropIfExists('request_offers');
        Schema::dropIfExists('requests');
        Schema::dropIfExists('saved_searches');
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('listing_view_log');
        Schema::dropIfExists('listing_stats');
        Schema::dropIfExists('listing_photos');
        Schema::dropIfExists('listings');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('company_documents');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('users');
    }
};
