<?php
require_once '../includes/security.php';
require_once '../includes/functions.php';

// Set content type
header('Content-Type: application/json');

// Check authentication
try {
    $currentUser = security()->checkAuthentication();
} catch (Exception $e) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Handle different request methods
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            handleGetRequest();
            break;
        case 'POST':
            handlePostRequest();
            break;
        case 'PUT':
            handlePutRequest();
            break;
        case 'DELETE':
            handleDeleteRequest();
            break;
        default:
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Server error',
        'message' => $e->getMessage()
    ]);
}

function handleGetRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('order_view') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Handle export requests
    if (isset($_GET['export'])) {
        handleExportRequest();
        return;
    }
    
    // Get specific order if ID is provided
    if (isset($_GET['id'])) {
        $orderId = (int)$_GET['id'];
        $order = getOrderById($orderId);
        
        if (!$order) {
            http_response_code(404);
            echo json_encode(['error' => 'Order not found']);
            return;
        }
        
        // Check branch access
        if (!security()->checkBranchAccess($order['branch_id'])) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied']);
            return;
        }
        
        // Get order items
        $orderItems = getOrderItems($orderId);
        
        echo json_encode([
            'success' => true,
            'order' => $order,
            'items' => $orderItems
        ]);
        return;
    }
    
    // Get filter parameters
    $filters = [
        'branch_id' => $currentUser['branch_id'],
        'status' => $_GET['status'] ?? '',
        'order_type' => $_GET['order_type'] ?? '',
        'date_from' => $_GET['date_from'] ?? '',
        'date_to' => $_GET['date_to'] ?? ''
    ];
    
    // Get orders list
    $orders = getOrders($filters);
    
    // Format order data
    foreach ($orders as &$order) {
        $order['created_at_formatted'] = formatDateTime($order['created_at']);
        $order['created_at_ago'] = formatTimeAgo($order['created_at']);
        $order['final_amount_formatted'] = formatCurrency($order['final_amount']);
        $order['discount_amount_formatted'] = formatCurrency($order['discount_amount']);
    }
    
    echo json_encode([
        'success' => true,
        'orders' => $orders,
        'total' => count($orders)
    ]);
}

function handlePostRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('order_create') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Get form data
    $data = $_POST;
    
    // Validate required fields
    $required = ['branch_id', 'order_type', 'items'];
    $errors = [];
    
    foreach ($required as $field) {
        if (empty($data[$field])) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
        }
    }
    
    // Check branch access
    if (!security()->checkBranchAccess($data['branch_id'])) {
        $errors['branch_id'] = 'You cannot create orders for this branch';
    }
    
    // Validate order type
    $validOrderTypes = ['dine-in', 'takeaway', 'delivery'];
    if (!empty($data['order_type']) && !in_array($data['order_type'], $validOrderTypes)) {
        $errors['order_type'] = 'Invalid order type';
    }
    
    // Validate items
    if (!empty($data['items'])) {
        if (!is_array($data['items'])) {
            $errors['items'] = 'Items must be an array';
        } elseif (empty($data['items'])) {
            $errors['items'] = 'At least one item is required';
        } else {
            foreach ($data['items'] as $index => $item) {
                if (empty($item['branch_menu_id']) || empty($item['quantity']) || $item['quantity'] <= 0) {
                    $errors["items_$index"] = "Item " . ($index + 1) . " is invalid";
                }
            }
        }
    }
    
    // Validate delivery address for delivery orders
    if ($data['order_type'] === 'delivery' && empty($data['delivery_address'])) {
        $errors['delivery_address'] = 'Delivery address is required for delivery orders';
    }
    
    // Validate table for dine-in orders
    if ($data['order_type'] === 'dine-in' && empty($data['table_id'])) {
        $errors['table_id'] = 'Table is required for dine-in orders';
    }
    
    if (!empty($errors)) {
        http_response_code(422);
        echo json_encode(['error' => 'Validation failed', 'errors' => $errors]);
        return;
    }
    
    try {
        $db = db();
        $db->beginTransaction();
        
        // Generate unique order ID
        $orderUid = generateOrderUid();
        
        // Calculate order totals
        $itemsSubtotal = 0;
        $orderItems = [];
        
        foreach ($data['items'] as $item) {
            // Get item details
            $branchMenu = $db->fetch("SELECT bm.*, mi.name_translation_key, mi.image_url 
                                        FROM BranchMenu bm 
                                        LEFT JOIN MenuItems_Global mi ON bm.item_id = mi.item_id 
                                        WHERE bm.branch_menu_id = ? AND bm.is_available = 1", 
                                        [$item['branch_menu_id']]);
            
            if (!$branchMenu) {
                throw new Exception('Item not found or unavailable');
            }
            
            $itemTotal = $branchMenu['price'] * $item['quantity'];
            $itemsSubtotal += $itemTotal;
            
            $orderItems[] = [
                'branch_menu_id' => $item['branch_menu_id'],
                'quantity' => $item['quantity'],
                'price_at_order' => $branchMenu['price'],
                'selected_modifiers' => json_encode($item['modifiers'] ?? []),
                'notes' => $item['notes'] ?? '',
                'item_total' => $itemTotal
            ];
        }
        
        // Calculate discounts
        $discountAmount = 0;
        if (!empty($data['promo_id'])) {
            // Validate and calculate promotion discount
            $promo = $db->fetch("SELECT * FROM Promotions WHERE promo_id = ? AND is_active = 1", 
                                [$data['promo_id']]);
            if ($promo) {
                if ($promo['type'] === 'PERCENTAGE') {
                    $discountAmount = $itemsSubtotal * ($promo['value'] / 100);
                } else {
                    $discountAmount = min($promo['value'], $itemsSubtotal);
                }
                
                // Check max discount amount
                if ($promo['max_discount_amount'] && $discountAmount > $promo['max_discount_amount']) {
                    $discountAmount = $promo['max_discount_amount'];
                }
            }
        }
        
        $subtotalAfterDiscount = $itemsSubtotal - $discountAmount;
        
        // Get branch settings for taxes and charges
        $branchSettings = $db->fetch("SELECT * FROM BranchSettings WHERE branch_id = ?", 
                                        [$data['branch_id']]);
        
        $serviceChargeAmount = 0;
        $vatAmount = 0;
        
        if ($branchSettings) {
            // Calculate service charge
            $serviceChargePercentage = $branchSettings['service_charge_percentage'] ?? 0;
            $serviceChargeAmount = $subtotalAfterDiscount * ($serviceChargePercentage / 100);
            
            // Calculate VAT
            $vatPercentage = $branchSettings['vat_percentage'] ?? 0;
            $vatAmount = ($subtotalAfterDiscount + $serviceChargeAmount) * ($vatPercentage / 100);
        }
        
        // Calculate delivery charge
        $deliveryChargeAmount = 0;
        if ($data['order_type'] === 'delivery') {
            $deliveryChargeAmount = 50; // Fixed delivery charge, can be made configurable
        }
        
        $finalAmount = $subtotalAfterDiscount + $serviceChargeAmount + $vatAmount + $deliveryChargeAmount;
        
        // Create order
        $orderData = [
            'order_uid' => $orderUid,
            'branch_id' => $data['branch_id'],
            'table_id' => $data['table_id'] ?? null,
            'promo_id' => $data['promo_id'] ?? null,
            'order_type' => $data['order_type'],
            'status' => 'pending',
            'items_subtotal' => $itemsSubtotal,
            'discount_amount' => $discountAmount,
            'subtotal_after_discount' => $subtotalAfterDiscount,
            'service_charge_amount' => $serviceChargeAmount,
            'vat_amount' => $vatAmount,
            'delivery_charge_amount' => $deliveryChargeAmount,
            'final_amount' => $finalAmount,
            'payment_status' => 'unpaid',
            'delivery_address' => $data['delivery_address'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'notes' => $data['notes'] ?? '',
            'staff_id' => $currentUser['user_id'],
            'applied_rates_snapshot' => json_encode([
                'service_charge_percentage' => $branchSettings['service_charge_percentage'] ?? 0,
                'vat_percentage' => $branchSettings['vat_percentage'] ?? 0
            ])
        ];
        
        $orderId = $db->insert('Orders', $orderData);
        
        // Create order items
        foreach ($orderItems as $index => $item) {
            $item['order_id'] = $orderId;
            $item['sequence_number'] = $index + 1;
            $db->insert('OrderItems', $item);
        }
        
        $db->commit();
        
        logActivity('ORDER_CREATED', "Created order: $orderUid", [
            'order_id' => $orderId,
            'order_uid' => $orderUid,
            'branch_id' => $data['branch_id'],
            'order_type' => $data['order_type'],
            'final_amount' => $finalAmount
        ]);
        
        echo json_encode([
            'success' => true,
            'order_id' => $orderId,
            'order_uid' => $orderUid,
            'message' => 'Order created successfully'
        ]);
        
    } catch (Exception $e) {
        $db->rollBack();
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to create order',
            'message' => $e->getMessage()
        ]);
    }
}

function handlePutRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('order_edit') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Get form data
    $data = $_POST;
    
    if (!isset($data['order_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Order ID is required']);
        return;
    }
    
    $orderId = (int)$data['order_id'];
    
    // Get existing order
    $existingOrder = getOrderById($orderId);
    if (!$existingOrder) {
        http_response_code(404);
        echo json_encode(['error' => 'Order not found']);
        return;
    }
    
    // Check branch access
    if (!security()->checkBranchAccess($existingOrder['branch_id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Validate status update
    if (!empty($data['status'])) {
        $validStatuses = ['pending', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled'];
        if (!in_array($data['status'], $validStatuses)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid status']);
            return;
        }
        
        // Validate status transition
        $validTransitions = [
            'pending' => ['confirmed', 'cancelled'],
            'confirmed' => ['preparing', 'cancelled'],
            'preparing' => ['ready', 'cancelled'],
            'ready' => ['completed'],
            'completed' => [],
            'cancelled' => []
        ];
        
        if (!in_array($data['status'], $validTransitions[$existingOrder['status']])) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid status transition from ' . $existingOrder['status'] . ' to ' . $data['status']]);
            return;
        }
    }
    
    try {
        $db = db();
        $db->beginTransaction();
        
        // Update order status
        if (!empty($data['status'])) {
            $affected = updateOrderStatus($orderId, $data['status'], $currentUser['user_id']);
            
            if ($affected > 0) {
                // Add staff notes if provided
                if (!empty($data['staff_notes'])) {
                    $db->update('Orders', [
                        'staff_notes' => $data['staff_notes'],
                        'updated_at' => date('Y-m-d H:i:s')
                    ], 'order_id = ?', [$orderId]);
                }
                
                // Log status change
                logActivity('ORDER_STATUS_UPDATED', "Updated order $orderId status to {$data['status']}", [
                    'order_id' => $orderId,
                    'old_status' => $existingOrder['status'],
                    'new_status' => $data['status'],
                    'staff_id' => $currentUser['user_id']
                ]);
                
                // Send notification for status change
                sendPushNotification(
                    $existingOrder['customer_id'] ?? 0,
                    'Order Status Updated',
                    "Your order #{$existingOrder['order_uid']} status is now " . ucfirst($data['status']),
                    [
                        'order_id' => $orderId,
                        'order_uid' => $existingOrder['order_uid'],
                        'status' => $data['status']
                    ]
                );
            }
        }
        
        // Update other fields if provided
        $updateData = [];
        if (isset($data['payment_status'])) {
            $updateData['payment_status'] = $data['payment_status'];
        }
        
        if (isset($data['staff_notes'])) {
            $updateData['staff_notes'] = $data['staff_notes'];
        }
        
        if (!empty($updateData)) {
            $updateData['updated_at'] = date('Y-m-d H:i:s');
            $db->update('Orders', $updateData, 'order_id = ?', [$orderId]);
        }
        
        $db->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Order updated successfully'
        ]);
        
    } catch (Exception $e) {
        $db->rollBack();
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to update order',
            'message' => $e->getMessage()
        ]);
    }
}

function handleDeleteRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('order_delete') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    $orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if ($orderId === 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Order ID required']);
        return;
    }
    
    // Get existing order
    $existingOrder = getOrderById($orderId);
    if (!$existingOrder) {
        http_response_code(404);
        echo json_encode(['error' => 'Order not found']);
        return;
    }
    
    // Check branch access
    if (!security()->checkBranchAccess($existingOrder['branch_id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    // Cannot delete completed orders
    if ($existingOrder['status'] === 'completed') {
        http_response_code(400);
        echo json_encode(['error' => 'Cannot delete completed orders']);
        return;
    }
    
    try {
        $db = db();
        $db->beginTransaction();
        
        // Cancel order instead of deleting
        $affected = updateOrderStatus($orderId, 'cancelled', $currentUser['user_id']);
        
        if ($affected > 0) {
            logActivity('ORDER_CANCELLED', "Cancelled order: {$existingOrder['order_uid']}", [
                'order_id' => $orderId,
                'order_uid' => $existingOrder['order_uid'],
                'staff_id' => $currentUser['user_id']
            ]);
            
            // Send notification for cancellation
            sendPushNotification(
                $existingOrder['customer_id'] ?? 0,
                'Order Cancelled',
                "Your order #{$existingOrder['order_uid']} has been cancelled",
                [
                    'order_id' => $orderId,
                    'order_uid' => $existingOrder['order_uid'],
                    'status' => 'cancelled'
                ]
            );
        }
        
        $db->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Order cancelled successfully'
        ]);
        
    } catch (Exception $e) {
        $db->rollBack();
        http_response_code(500);
        echo json_encode([
            'error' => 'Failed to cancel order',
            'message' => $e->getMessage()
        ]);
    }
}

function handleExportRequest() {
    global $currentUser;
    
    // Check permissions
    if (!security()->checkPermission('order_view') && !security()->checkPermission('admin_full_access')) {
        http_response_code(403);
        echo json_encode(['error' => 'Access denied']);
        return;
    }
    
    $format = $_GET['export'];
    
    // Get filter parameters
    $filters = [
        'branch_id' => $currentUser['branch_id'],
        'status' => $_GET['status'] ?? '',
        'order_type' => $_GET['order_type'] ?? '',
        'date_from' => $_GET['date_from'] ?? '',
        'date_to' => $_GET['date_to'] ?? ''
    ];
    
    $orders = getOrders($filters);
    
    // Format data for export
    $exportData = [];
    foreach ($orders as $order) {
        $exportData[] = [
            'Order ID' => $order['order_uid'],
            'Branch' => $order['branch_name'],
            'Type' => $order['order_type'],
            'Status' => $order['status'],
            'Items Count' => $order['item_count'],
            'Subtotal' => $order['items_subtotal'],
            'Discount' => $order['discount_amount'],
            'Service Charge' => $order['service_charge_amount'],
            'VAT' => $order['vat_amount'],
            'Delivery Charge' => $order['delivery_charge_amount'],
            'Final Amount' => $order['final_amount'],
            'Payment Status' => $order['payment_status'],
            'Customer Phone' => $order['customer_phone'] ?: 'Walk-in',
            'Table' => $order['table_identifier'] ?: 'N/A',
            'Created At' => formatDateTime($order['created_at']),
            'Staff' => $order['staff_name']
        ];
    }
    
    if ($format === 'csv') {
        exportToCSV($exportData, 'orders_' . date('Y-m-d') . '.csv');
    } elseif ($format === 'json') {
        exportToJSON($exportData, 'orders_' . date('Y-m-d') . '.json');
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid export format']);
    }
}

function generateOrderUid() {
    $prefix = 'ORD';
    $date = date('Ymd');
    $random = mt_rand(1000, 9999);
    return $prefix . $date . $random;
}
?>