<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerAsset;
use App\Models\Domain;
use App\Models\License;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderAsset;
use App\Models\ServiceOrderDiagnostic;
use App\Models\ServiceOrderItem;
use App\Models\Subcategory;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\User;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Companies
        if (Schema::hasColumn('companies', 'tax_id') && !Schema::hasColumn('companies', 'taxid')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->renameColumn('tax_id', 'taxid');
            });
        }

        // 2. Suppliers
        if (Schema::hasColumn('suppliers', 'tax_id') && !Schema::hasColumn('suppliers', 'taxid')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->renameColumn('tax_id', 'taxid');
            });
        }

        // 3. Subcategories
        Schema::table('subcategories', function (Blueprint $table) {
            if (!Schema::hasColumn('subcategories', 'category_id')) {
                $table->foreignIdFor(Category::class)->constrained();
            }
        });

        // 4. Products
        if (Schema::hasColumn('products', 'whosale_price') && !Schema::hasColumn('products', 'wholesale_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->renameColumn('whosale_price', 'wholesale_price');
            });
        }

        // 5. Product prices
        Schema::table('product_prices', function (Blueprint $table) {
            if (!Schema::hasColumn('product_prices', 'product_id')) {
                $table->foreignIdFor(Product::class)->constrained();
            }
        });

        // 6. Product taxes
        Schema::table('product_taxes', function (Blueprint $table) {
            if (!Schema::hasColumn('product_taxes', 'product_id')) {
                $table->foreignIdFor(Product::class)->constrained();
            }
            if (!Schema::hasColumn('product_taxes', 'tax_id')) {
                $table->foreignIdFor(Tax::class)->constrained();
            }
        });
        try {
            Schema::table('product_taxes', function (Blueprint $table) {
                $table->primary(['product_id', 'tax_id']);
            });
        } catch (\Throwable $e) {}

        // 7. Customer assets
        Schema::table('customer_assets', function (Blueprint $table) {
            if (!Schema::hasColumn('customer_assets', 'customer_id')) {
                $table->foreignIdFor(Customer::class)->constrained();
            }
            if (!Schema::hasColumn('customer_assets', 'product_id')) {
                $table->foreignIdFor(Product::class)->constrained();
            }
            if (!Schema::hasColumn('customer_assets', 'category_id')) {
                $table->foreignIdFor(Category::class)->constrained();
            }
            if (!Schema::hasColumn('customer_assets', 'subcategory_id')) {
                $table->foreignIdFor(Subcategory::class)->constrained();
            }
            if (!Schema::hasColumn('customer_assets', 'brand_id')) {
                $table->foreignIdFor(Brand::class)->constrained();
            }
        });

        // 8. Service orders
        Schema::table('service_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('service_orders', 'customer_id')) {
                $table->foreignIdFor(Customer::class)->constrained();
            }
            if (!Schema::hasColumn('service_orders', 'technician_id')) {
                $table->foreignIdFor(User::class, 'technician_id')->constrained();
            }
            if (!Schema::hasColumn('service_orders', 'warranty_days')) {
                $table->smallInteger('warranty_days')->unsigned();
            }
            if (!Schema::hasColumn('service_orders', 'created_by')) {
                $table->foreignIdFor(User::class, 'created_by')->constrained();
            }
        });

        // 9. Service order assets
        Schema::table('service_order_assets', function (Blueprint $table) {
            if (!Schema::hasColumn('service_order_assets', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('service_order_assets', 'customer_asset_id')) {
                $table->foreignIdFor(CustomerAsset::class)->constrained();
            }
        });

        // 10. Rename order_items
        if (Schema::hasTable('order_items') && !Schema::hasTable('service_order_items')) {
            Schema::rename('order_items', 'service_order_items');
        }

        // 11. Service order items columns
        if (Schema::hasTable('service_order_items')) {
            Schema::table('service_order_items', function (Blueprint $table) {
                if (!Schema::hasColumn('service_order_items', 'service_order_id')) {
                    $table->foreignIdFor(ServiceOrder::class)->constrained();
                }
                if (!Schema::hasColumn('service_order_items', 'service_order_asset_id')) {
                    $table->foreignIdFor(ServiceOrderAsset::class)->constrained();
                }
                if (!Schema::hasColumn('service_order_items', 'product_id')) {
                    $table->foreignIdFor(Product::class)->constrained();
                }
            });
        }

        // 12. Service order diagnostics
        Schema::table('service_order_diagnostics', function (Blueprint $table) {
            if (!Schema::hasColumn('service_order_diagnostics', 'service_order_asset_id')) {
                $table->foreignIdFor(ServiceOrderAsset::class)->constrained();
            }
            if (!Schema::hasColumn('service_order_diagnostics', 'technician_id')) {
                $table->foreignIdFor(User::class, 'technician_id')->constrained();
            }
        });

        // 13. Diagnostic tests
        Schema::table('diagnostic_tests', function (Blueprint $table) {
            if (!Schema::hasColumn('diagnostic_tests', 'service_order_diagnostic_id')) {
                $table->foreignIdFor(ServiceOrderDiagnostic::class)->constrained();
            }
        });

        // 14. Service order authorizations
        Schema::table('service_order_authorizations', function (Blueprint $table) {
            if (!Schema::hasColumn('service_order_authorizations', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('service_order_authorizations', 'status')) {
                $table->string('status', 20)->default('pending')->index();
            }
        });

        // 15. Work activities
        Schema::table('work_activities', function (Blueprint $table) {
            if (!Schema::hasColumn('work_activities', 'service_order_asset_id')) {
                $table->foreignIdFor(ServiceOrderAsset::class)->constrained();
            }
            if (!Schema::hasColumn('work_activities', 'technician_id')) {
                $table->foreignIdFor(User::class, 'technician_id')->constrained();
            }
        });

        // 16. Final tests
        Schema::table('final_tests', function (Blueprint $table) {
            if (!Schema::hasColumn('final_tests', 'service_order_asset_id')) {
                $table->foreignIdFor(ServiceOrderAsset::class)->constrained();
            }
            if (!Schema::hasColumn('final_tests', 'performed_by')) {
                $table->foreignIdFor(User::class, 'performed_by')->constrained();
            }
        });

        // 17. Service order status history
        Schema::table('service_order_status_history', function (Blueprint $table) {
            if (!Schema::hasColumn('service_order_status_history', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
        });

        // 18. Service order evidences
        Schema::table('service_order_evidences', function (Blueprint $table) {
            if (!Schema::hasColumn('service_order_evidences', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('service_order_evidences', 'service_order_asset_id')) {
                $table->foreignIdFor(ServiceOrderAsset::class)->constrained();
            }
            if (!Schema::hasColumn('service_order_evidences', 'original_name')) {
                $table->string('original_name', 255);
            }
        });

        // 19. Service visits
        Schema::table('service_visits', function (Blueprint $table) {
            if (!Schema::hasColumn('service_visits', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('service_visits', 'technician_id')) {
                $table->foreignIdFor(User::class, 'technician_id')->constrained();
            }
        });

        // 20. Service order backups
        Schema::table('service_order_backups', function (Blueprint $table) {
            if (!Schema::hasColumn('service_order_backups', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('service_order_backups', 'service_order_asset_id')) {
                $table->foreignIdFor(ServiceOrderAsset::class)->constrained();
            }
        });

        // 21. Service order deliveries
        Schema::table('service_order_deliveries', function (Blueprint $table) {
            if (!Schema::hasColumn('service_order_deliveries', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
        });

        // 22. Payments
        Schema::table('payments', function (Blueprint $table) {
            if (!Schema::hasColumn('payments', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('payments', 'received_by_user_id')) {
                $table->foreignIdFor(User::class, 'received_by_user_id')->constrained();
            }
        });

        // 23. Purchases
        Schema::table('purchases', function (Blueprint $table) {
            if (!Schema::hasColumn('purchases', 'supplier_id')) {
                $table->foreignIdFor(Supplier::class)->constrained();
            }
            if (!Schema::hasColumn('purchases', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('purchases', 'created_by')) {
                $table->foreignIdFor(User::class, 'created_by')->constrained();
            }
        });

        // 24. Purchase items
        Schema::table('purchase_items', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_items', 'purchase_id')) {
                $table->foreignIdFor(Purchase::class)->constrained();
            }
            if (!Schema::hasColumn('purchase_items', 'product_id')) {
                $table->foreignIdFor(Product::class)->constrained();
            }
            if (!Schema::hasColumn('purchase_items', 'service_order_item_id')) {
                $table->foreignIdFor(ServiceOrderItem::class)->constrained();
            }
            if (!Schema::hasColumn('purchase_items', 'service_order_asset_id')) {
                $table->foreignIdFor(ServiceOrderAsset::class)->constrained();
            }
        });

        // 25. Purchase tracking events
        Schema::table('purchase_tracking_events', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_tracking_events', 'purchase_id')) {
                $table->foreignIdFor(Purchase::class)->constrained();
            }
        });

        // 26. Inventory movements
        Schema::table('inventory_movements', function (Blueprint $table) {
            if (!Schema::hasColumn('inventory_movements', 'product_id')) {
                $table->foreignIdFor(Product::class)->constrained();
            }
            if (!Schema::hasColumn('inventory_movements', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('inventory_movements', 'purchase_id')) {
                $table->foreignIdFor(Purchase::class)->constrained();
            }
            if (!Schema::hasColumn('inventory_movements', 'user_id')) {
                $table->foreignIdFor(User::class)->constrained();
            }
        });

        // 27. Asset components
        Schema::table('asset_components', function (Blueprint $table) {
            if (!Schema::hasColumn('asset_components', 'customer_asset_id')) {
                $table->foreignIdFor(CustomerAsset::class)->constrained();
            }
            if (!Schema::hasColumn('asset_components', 'product_id')) {
                $table->foreignIdFor(Product::class)->constrained();
            }
            if (!Schema::hasColumn('asset_components', 'purchase_item_id')) {
                $table->foreignIdFor(PurchaseItem::class)->constrained();
            }
            if (!Schema::hasColumn('asset_components', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
        });

        // 28. Licenses
        Schema::table('licenses', function (Blueprint $table) {
            if (!Schema::hasColumn('licenses', 'customer_id')) {
                $table->foreignIdFor(Customer::class)->constrained();
            }
            if (!Schema::hasColumn('licenses', 'customer_asset_id')) {
                $table->foreignIdFor(CustomerAsset::class)->constrained();
            }
            if (!Schema::hasColumn('licenses', 'product_id')) {
                $table->foreignIdFor(Product::class)->constrained();
            }
            if (!Schema::hasColumn('licenses', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
        });

        // 29. License renewals
        Schema::table('license_renewals', function (Blueprint $table) {
            if (!Schema::hasColumn('license_renewals', 'license_id')) {
                $table->foreignIdFor(License::class)->constrained();
            }
            if (!Schema::hasColumn('license_renewals', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
            if (!Schema::hasColumn('license_renewals', 'created_by')) {
                $table->foreignIdFor(User::class, 'created_by')->constrained();
            }
        });

        // 30. Used equipment purchases
        Schema::table('used_equipment_purchases', function (Blueprint $table) {
            if (!Schema::hasColumn('used_equipment_purchases', 'service_order_id')) {
                $table->foreignIdFor(ServiceOrder::class)->constrained();
            }
        });

        // 31. Domain email accounts
        Schema::table('domain_email_accounts', function (Blueprint $table) {
            if (!Schema::hasColumn('domain_email_accounts', 'domain_id')) {
                $table->foreignIdFor(Domain::class)->constrained();
            }
        });

        // 32. Audit logs
        Schema::table('audit_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('audit_logs', 'user_id')) {
                $table->foreignIdFor(User::class)->constrained();
            }
        });
        try {
            Schema::table('audit_logs', function (Blueprint $table) {
                $table->index(['entity_type', 'entity_id']);
            });
        } catch (\Throwable $e) {}

        // 33. Folio sequences
        try {
            Schema::table('folio_sequences', function (Blueprint $table) {
                $table->unique(['sequence_type', 'year']);
            });
        } catch (\Throwable $e) {}
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            if (Schema::hasColumn('companies', 'taxid')) {
                $table->renameColumn('taxid', 'tax_id');
            }
        });

        Schema::table('suppliers', function (Blueprint $table) {
            if (Schema::hasColumn('suppliers', 'taxid')) {
                $table->renameColumn('taxid', 'tax_id');
            }
        });

        Schema::table('subcategories', function (Blueprint $table) {
            if (Schema::hasColumn('subcategories', 'category_id')) {
                $table->dropConstrainedForeignId('category_id');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'wholesale_price')) {
                $table->renameColumn('wholesale_price', 'whosale_price');
            }
        });

        Schema::table('product_prices', function (Blueprint $table) {
            if (Schema::hasColumn('product_prices', 'product_id')) {
                $table->dropConstrainedForeignId('product_id');
            }
        });

        Schema::table('product_taxes', function (Blueprint $table) {
            if (Schema::hasColumn('product_taxes', 'product_id')) {
                $table->dropConstrainedForeignId('product_id');
            }
            if (Schema::hasColumn('product_taxes', 'tax_id')) {
                $table->dropConstrainedForeignId('tax_id');
            }
        });

        Schema::table('customer_assets', function (Blueprint $table) {
            if (Schema::hasColumn('customer_assets', 'customer_id')) $table->dropConstrainedForeignId('customer_id');
            if (Schema::hasColumn('customer_assets', 'product_id')) $table->dropConstrainedForeignId('product_id');
            if (Schema::hasColumn('customer_assets', 'category_id')) $table->dropConstrainedForeignId('category_id');
            if (Schema::hasColumn('customer_assets', 'subcategory_id')) $table->dropConstrainedForeignId('subcategory_id');
            if (Schema::hasColumn('customer_assets', 'brand_id')) $table->dropConstrainedForeignId('brand_id');
        });

        Schema::table('service_orders', function (Blueprint $table) {
            if (Schema::hasColumn('service_orders', 'customer_id')) $table->dropConstrainedForeignId('customer_id');
            if (Schema::hasColumn('service_orders', 'technician_id')) $table->dropConstrainedForeignId('technician_id');
            if (Schema::hasColumn('service_orders', 'warranty_days')) $table->dropColumn('warranty_days');
            if (Schema::hasColumn('service_orders', 'created_by')) $table->dropConstrainedForeignId('created_by');
        });

        Schema::table('service_order_assets', function (Blueprint $table) {
            if (Schema::hasColumn('service_order_assets', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('service_order_assets', 'customer_asset_id')) $table->dropConstrainedForeignId('customer_asset_id');
        });

        if (Schema::hasTable('service_order_items')) {
            Schema::rename('service_order_items', 'order_items');
        }

        Schema::table('order_items', function (Blueprint $table) {
            if (Schema::hasColumn('order_items', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('order_items', 'service_order_asset_id')) $table->dropConstrainedForeignId('service_order_asset_id');
            if (Schema::hasColumn('order_items', 'product_id')) $table->dropConstrainedForeignId('product_id');
        });

        Schema::table('service_order_diagnostics', function (Blueprint $table) {
            if (Schema::hasColumn('service_order_diagnostics', 'service_order_asset_id')) $table->dropConstrainedForeignId('service_order_asset_id');
            if (Schema::hasColumn('service_order_diagnostics', 'technician_id')) $table->dropConstrainedForeignId('technician_id');
        });

        Schema::table('diagnostic_tests', function (Blueprint $table) {
            if (Schema::hasColumn('diagnostic_tests', 'service_order_diagnostic_id')) {
                $table->dropConstrainedForeignId('service_order_diagnostic_id');
            }
        });

        Schema::table('service_order_authorizations', function (Blueprint $table) {
            if (Schema::hasColumn('service_order_authorizations', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('service_order_authorizations', 'status')) $table->dropColumn('status');
        });

        Schema::table('work_activities', function (Blueprint $table) {
            if (Schema::hasColumn('work_activities', 'service_order_asset_id')) $table->dropConstrainedForeignId('service_order_asset_id');
            if (Schema::hasColumn('work_activities', 'technician_id')) $table->dropConstrainedForeignId('technician_id');
        });

        Schema::table('final_tests', function (Blueprint $table) {
            if (Schema::hasColumn('final_tests', 'service_order_asset_id')) $table->dropConstrainedForeignId('service_order_asset_id');
            if (Schema::hasColumn('final_tests', 'performed_by')) $table->dropConstrainedForeignId('performed_by');
        });

        Schema::table('service_order_status_history', function (Blueprint $table) {
            if (Schema::hasColumn('service_order_status_history', 'service_order_id')) {
                $table->dropConstrainedForeignId('service_order_id');
            }
        });

        Schema::table('service_order_evidences', function (Blueprint $table) {
            if (Schema::hasColumn('service_order_evidences', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('service_order_evidences', 'service_order_asset_id')) $table->dropConstrainedForeignId('service_order_asset_id');
            if (Schema::hasColumn('service_order_evidences', 'original_name')) $table->dropColumn('original_name');
        });

        Schema::table('service_visits', function (Blueprint $table) {
            if (Schema::hasColumn('service_visits', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('service_visits', 'technician_id')) $table->dropConstrainedForeignId('technician_id');
        });

        Schema::table('service_order_backups', function (Blueprint $table) {
            if (Schema::hasColumn('service_order_backups', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('service_order_backups', 'service_order_asset_id')) $table->dropConstrainedForeignId('service_order_asset_id');
        });

        Schema::table('service_order_deliveries', function (Blueprint $table) {
            if (Schema::hasColumn('service_order_deliveries', 'service_order_id')) {
                $table->dropConstrainedForeignId('service_order_id');
            }
        });

        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('payments', 'received_by_user_id')) $table->dropConstrainedForeignId('received_by_user_id');
        });

        Schema::table('purchases', function (Blueprint $table) {
            if (Schema::hasColumn('purchases', 'supplier_id')) $table->dropConstrainedForeignId('supplier_id');
            if (Schema::hasColumn('purchases', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('purchases', 'created_by')) $table->dropConstrainedForeignId('created_by');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            if (Schema::hasColumn('purchase_items', 'purchase_id')) $table->dropConstrainedForeignId('purchase_id');
            if (Schema::hasColumn('purchase_items', 'product_id')) $table->dropConstrainedForeignId('product_id');
            if (Schema::hasColumn('purchase_items', 'service_order_item_id')) $table->dropConstrainedForeignId('service_order_item_id');
            if (Schema::hasColumn('purchase_items', 'service_order_asset_id')) $table->dropConstrainedForeignId('service_order_asset_id');
        });

        Schema::table('purchase_tracking_events', function (Blueprint $table) {
            if (Schema::hasColumn('purchase_tracking_events', 'purchase_id')) {
                $table->dropConstrainedForeignId('purchase_id');
            }
        });

        Schema::table('inventory_movements', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_movements', 'product_id')) $table->dropConstrainedForeignId('product_id');
            if (Schema::hasColumn('inventory_movements', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('inventory_movements', 'purchase_id')) $table->dropConstrainedForeignId('purchase_id');
            if (Schema::hasColumn('inventory_movements', 'user_id')) $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('asset_components', function (Blueprint $table) {
            if (Schema::hasColumn('asset_components', 'customer_asset_id')) $table->dropConstrainedForeignId('customer_asset_id');
            if (Schema::hasColumn('asset_components', 'product_id')) $table->dropConstrainedForeignId('product_id');
            if (Schema::hasColumn('asset_components', 'purchase_item_id')) $table->dropConstrainedForeignId('purchase_item_id');
            if (Schema::hasColumn('asset_components', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
        });

        Schema::table('licenses', function (Blueprint $table) {
            if (Schema::hasColumn('licenses', 'customer_id')) $table->dropConstrainedForeignId('customer_id');
            if (Schema::hasColumn('licenses', 'customer_asset_id')) $table->dropConstrainedForeignId('customer_asset_id');
            if (Schema::hasColumn('licenses', 'product_id')) $table->dropConstrainedForeignId('product_id');
            if (Schema::hasColumn('licenses', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
        });

        Schema::table('license_renewals', function (Blueprint $table) {
            if (Schema::hasColumn('license_renewals', 'license_id')) $table->dropConstrainedForeignId('license_id');
            if (Schema::hasColumn('license_renewals', 'service_order_id')) $table->dropConstrainedForeignId('service_order_id');
            if (Schema::hasColumn('license_renewals', 'created_by')) $table->dropConstrainedForeignId('created_by');
        });

        Schema::table('used_equipment_purchases', function (Blueprint $table) {
            if (Schema::hasColumn('used_equipment_purchases', 'service_order_id')) {
                $table->dropConstrainedForeignId('service_order_id');
            }
        });

        Schema::table('domain_email_accounts', function (Blueprint $table) {
            if (Schema::hasColumn('domain_email_accounts', 'domain_id')) {
                $table->dropConstrainedForeignId('domain_id');
            }
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            if (Schema::hasColumn('audit_logs', 'user_id')) {
                $table->dropConstrainedForeignId('user_id');
            }
        });
    }
};