<?php
// Start session and check authentication
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['studentId']) || empty($_SESSION['user']['studentId'])) {
    header('Location: https://qmscharlie.byethost5.com/Frontend/Personnel/Signin.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>History - SeQueueR</title>
    <link rel="icon" type="image/png" href="/Frontend/favicon.php">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Include Working Header -->
    <?php include 'Header.php'; ?>
    
    <!-- Main Content -->
    <main class="bg-gray-50 min-h-screen">
        <div class="py-8 px-6 md:px-10 mx-4 md:mx-8 lg:mx-12">
            <!-- Header Section -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 class="text-3xl font-bold" style="color: #003366;">Transaction History</h1>
                        <p class="text-gray-600 mt-2">View and manage your past queue transactions</p>
                    </div>
                    <!-- Export Dropdown -->
                    <div class="mt-4 sm:mt-0 relative" id="exportDropdown">
                        <button id="exportBtn" class="bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2 px-4 rounded-lg flex items-center space-x-2" onclick="toggleExportDropdown(event)">
                            <i class="fas fa-download text-white"></i>
                            <span>Export</span>
                            <i class="fas fa-chevron-down ml-1 text-white"></i>
                        </button>
                        
                        <!-- Dropdown Menu -->
                        <div id="exportMenu" class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg border border-gray-200 hidden z-10">
                            <div class="py-2">
                                <div class="px-4 py-2 text-sm font-medium text-gray-700 border-b border-gray-100">
                                    File Type
                                </div>
                                <div class="py-1">
                                    <button onclick="exportToPDF()" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 flex items-center space-x-3">
                                        <div class="w-6 h-6 bg-red-500 rounded flex items-center justify-center">
                                            <span class="text-white text-xs font-bold">PDF</span>
                                        </div>
                                        <span>PDF</span>
                                    </button>
                                    <button onclick="exportToExcel()" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 flex items-center space-x-3">
                                        <div class="w-6 h-6 bg-green-500 rounded flex items-center justify-center">
                                            <span class="text-white text-xs font-bold">X</span>
                                        </div>
                                        <span>Excel</span>
                                    </button>
                                    <button onclick="exportToCSV()" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 flex items-center space-x-3">
                                        <div class="w-6 h-6 bg-blue-500 rounded flex items-center justify-center">
                                            <span class="text-white text-xs font-bold">CSV</span>
                                        </div>
                                        <span>CSV</span>
                                    </button>
                                    <button onclick="exportToWord()" class="w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 flex items-center space-x-3">
                                        <div class="w-6 h-6 bg-blue-600 rounded flex items-center justify-center">
                                            <span class="text-white text-xs font-bold">W</span>
                                        </div>
                                        <span>Word</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Search and Filter Bar -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4 mb-6">
                <div class="flex flex-col lg:flex-row lg:items-center lg:space-x-4 space-y-4 lg:space-y-0">
                    <!-- Search Input -->
                    <div class="flex-1">
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-search text-gray-400"></i>
                            </div>
                            <input type="text" id="searchInput" class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-blue-500 focus:border-blue-500" placeholder="Search by queue number, student name, or ...">
                        </div>
                    </div>
                    
                    <!-- Filter Dropdowns -->
                    <div class="flex flex-col sm:flex-row sm:items-center sm:space-x-4 space-y-4 sm:space-y-0 flex-shrink-0">
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-calendar text-gray-400"></i>
                            </div>
                            <select id="dateRangeFilter" class="appearance-none bg-white border border-gray-300 rounded-md pl-10 pr-8 py-2 min-w-[180px] focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                <option value="">Select Date Range</option>
                                <option value="today">Today</option>
                                <option value="week">This Week</option>
                                <option value="month">This Month</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                <i class="fas fa-chevron-down text-gray-400"></i>
                            </div>
                        </div>
                        
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-circle text-gray-400"></i>
                            </div>
                            <select id="statusFilter" class="appearance-none bg-white border border-gray-300 rounded-md pl-10 pr-8 py-2 min-w-[150px] focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                <option value="">All Statuses</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="completed">Completed</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                <i class="fas fa-chevron-down text-gray-400"></i>
                            </div>
                        </div>
                        
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-file-alt text-gray-400"></i>
                            </div>
                            <select id="serviceFilter" class="appearance-none bg-white border border-gray-300 rounded-md pl-10 pr-8 py-2 min-w-[150px] focus:outline-none focus:ring-blue-500 focus:border-blue-500">
                                <option value="">All Services</option>
                                <option value="approval-letter">Approval Letter</option>
                                <option value="certificate-request">Certificate Request</option>
                                <option value="good-moral">Good Moral Certificate</option>
                                <option value="insurance-payment">Insurance Payment</option>
                                <option value="temporary-gate-pass">Temporary Gate Pass</option>
                                <option value="transcript-of-records">Transcript of Records</option>
                                <option value="uniform-exemption">Uniform Exemption</option>
                            </select>
                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                <i class="fas fa-chevron-down text-gray-400"></i>
                            </div>
                        </div>
                        
                        <button id="clearFiltersBtn" class="bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium py-2 px-4 rounded-md flex items-center space-x-2 whitespace-nowrap border border-gray-300">
                            <i class="fas fa-sync-alt"></i>
                            <span>Clear Filters</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Transaction Table -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 border border-gray-300 rounded-t-lg" id="transactionTable">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 rounded-tl-lg cursor-pointer hover:bg-gray-100" onclick="sortTable('queueNumber')">
                                    <div class="flex items-center space-x-1">
                                        <span>Queue Number</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-queueNumber"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('studentName')">
                                    <div class="flex items-center space-x-1">
                                        <span>Student Name</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-studentName"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300">Service Type</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('status')">
                                    <div class="flex items-center space-x-1">
                                        <span>Status</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-status"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 cursor-pointer hover:bg-gray-100" onclick="sortTable('dateTime')">
                                    <div class="flex items-center space-x-1">
                                        <span>Date & Time</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-dateTime"></i>
                                    </div>
                                </th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase border-b border-gray-300 rounded-tr-lg cursor-pointer hover:bg-gray-100" onclick="sortTable('waitTime')">
                                    <div class="flex items-center space-x-1">
                                        <span>Wait Time</span>
                                        <i class="fas fa-sort text-gray-400" id="sortIcon-waitTime"></i>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody id="transactionTableBody" class="bg-white divide-y divide-gray-200">
                            <!-- Data will be populated by JavaScript -->
                        </tbody>
                    </table>
                </div>

            <!-- Pagination -->
            <div id="paginationContainer" class="hidden">
                <div class="bg-white border-l border-r border-b border-gray-300 rounded-b-lg px-6 py-4" style="background-color: #F9FAFB;">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                        <div class="text-sm mb-4 sm:mb-0" style="color: #485563;">
                            Showing <span id="showingFrom">0</span> to <span id="showingTo">0</span> of <span id="totalResults">0</span> results
                        </div>
                        <div id="pagination" class="flex items-center space-x-2">
                            <!-- Pagination will be generated dynamically -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <!-- Include Footer -->
    <?php include '../../Footer.php'; ?>
    
    <script>
        // Backend-ready JavaScript for Transaction History
        let transactions = [];
        let currentPage = 1;
        let totalPages = 1;
        let itemsPerPage = 10;
        let currentSort = { column: 'dateTime', direction: 'desc' };
        let currentFilters = {
            search: '',
            dateRange: '',
            status: '',
            service: ''
        };
        
        // Initialize the interface
        document.addEventListener('DOMContentLoaded', function() {
            // Set initial sort icon for dateTime column (newest first)
            const dateTimeSortIcon = document.getElementById('sortIcon-dateTime');
            if (dateTimeSortIcon && currentSort.column === 'dateTime') {
                dateTimeSortIcon.className = currentSort.direction === 'desc' 
                    ? 'fas fa-sort-down text-gray-600' 
                    : 'fas fa-sort-up text-gray-600';
            }
            
            loadTransactionHistory();
            setupEventListeners();
        });
        
        // Load transaction history from backend
        function loadTransactionHistory() {
            const backendColumn = currentSort.column ? getBackendColumnName(currentSort.column) : 'created_at';
            const sortDirection = currentSort.direction || 'desc';
            const params = new URLSearchParams({
                page: currentPage,
                limit: itemsPerPage,
                search: currentFilters.search || '',
                date_range: currentFilters.dateRange || '',
                status: currentFilters.status || '',
                service: currentFilters.service || '',
                sort_column: backendColumn,
                sort_direction: sortDirection
            });
            
            // Update sort icon for dateTime column on initial load
            if (currentSort.column === 'dateTime' && !document.getElementById('sortIcon-dateTime').classList.contains('fa-sort-down')) {
                const sortIcon = document.getElementById('sortIcon-dateTime');
                if (sortIcon) {
                    sortIcon.className = sortDirection === 'asc' 
                        ? 'fas fa-sort-up text-gray-600' 
                        : 'fas fa-sort-down text-gray-600';
                }
            }
            
            fetch(`history_api.php?${params}`)
                .then(response => {
                    if (response.status === 401) {
                        window.location.href = '../Signin.php';
                        return null;
                    }
                    return response.json();
                })
                .then(data => {
                    if (data && data.success) {
                        transactions = data.transactions || [];
                        totalPages = data.totalPages || 1;
                        // Update total results if provided
                        if (data.totalRows !== undefined) {
                            document.getElementById('totalResults').textContent = data.totalRows;
                        }
                        updateTransactionTable();
                        updatePagination();
                        updateExportButton();
                    } else {
                        transactions = [];
                        totalPages = 1;
                        updateTransactionTable();
                        updatePagination();
                        updateExportButton();
                    }
                })
                .catch(error => {
                    console.error('Error loading transaction history:', error);
                    transactions = [];
                    totalPages = 1;
                    updateTransactionTable();
                    updatePagination();
                    updateExportButton();
                });
        }
        
        // Service icons mapping
        const serviceIcons = {
            'good-moral': { icon: 'fa-star', color: '#FFD700' },
            'Good Moral': { icon: 'fa-star', color: '#FFD700' },
            'insurance-payment': { icon: 'fa-money-bill-wave', color: '#10B981' },
            'Insurance Payment': { icon: 'fa-money-bill-wave', color: '#10B981' },
            'approval-letter': { icon: 'fa-file-signature', color: '#3B82F6' },
            'Approval Letter': { icon: 'fa-file-signature', color: '#3B82F6' },
            'temporary-gate-pass': { icon: 'fa-id-card', color: '#8B5CF6' },
            'Temporary Gate Pass': { icon: 'fa-id-card', color: '#8B5CF6' },
            'certificate-request': { icon: 'fa-id-card', color: '#10B981' },
            'Certificate Request': { icon: 'fa-id-card', color: '#10B981' },
            'transcript-of-records': { icon: 'fa-file-alt', color: '#3B82F6' },
            'Transcript of Records': { icon: 'fa-file-alt', color: '#3B82F6' },
            'uniform-exemption': { icon: 'fa-tshirt', color: '#F59E0B' },
            'Uniform Exemption': { icon: 'fa-tshirt', color: '#F59E0B' }
        };
        
        // Update transaction table
        function updateTransactionTable() {
            const tbody = document.getElementById('transactionTableBody');
            const table = document.getElementById('transactionTable');
            const paginationContainer = document.getElementById('paginationContainer');
            const transactionCount = transactions.length;
            const hasPagination = totalPages > 1;
            
            // Update table rounded corners based on pagination
            if (table) {
                if (hasPagination) {
                    table.classList.remove('rounded-b-lg');
                    table.classList.add('rounded-t-lg');
                } else {
                    table.classList.remove('rounded-t-lg');
                    table.classList.add('rounded-lg');
                }
            }
            
            if (transactions.length === 0) {
                const roundedClass = hasPagination ? '' : 'rounded-b-lg';
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center ${roundedClass}">
                            <div class="flex flex-col items-center">
                                <i class="fas fa-history text-gray-300 text-4xl mb-4"></i>
                                <h3 class="text-lg font-medium text-gray-900 mb-2">No transactions found</h3>
                                <p class="text-gray-500">No transaction history available at the moment.</p>
                            </div>
                        </td>
                    </tr>
                `;
                return;
            }
            
            tbody.innerHTML = transactions.map((transaction, index) => {
                const isLastRow = (index === transactionCount - 1);
                const firstCellClass = (isLastRow && !hasPagination) ? 'px-6 py-4 whitespace-nowrap border-b-0 rounded-bl-lg' : (isLastRow && hasPagination ? 'px-6 py-4 whitespace-nowrap border-b border-gray-200' : 'px-6 py-4 whitespace-nowrap border-b border-gray-200');
                const middleCellClass = (isLastRow && !hasPagination) ? 'px-6 py-4 whitespace-nowrap border-b-0' : 'px-6 py-4 whitespace-nowrap border-b border-gray-200';
                const lastCellClass = (isLastRow && !hasPagination) ? 'px-6 py-4 whitespace-nowrap text-sm text-gray-900 border-b-0 rounded-br-lg' : 'px-6 py-4 whitespace-nowrap text-sm text-gray-900 border-b border-gray-200';
                
                const queueColor = transaction.priority === 'priority' ? '#DAA520' : '#003366';
                const serviceCode = transaction.serviceCode || '';
                const serviceIcon = serviceIcons[serviceCode] || { icon: 'fa-file', color: '#6B7280' };
                
                return `
                <tr class="hover:bg-gray-50">
                    <td class="${firstCellClass}">
                        <div class="flex items-center">
                            ${transaction.priority === 'priority' ? '<i class="fas fa-star mr-2" style="color: #DAA520;"></i>' : ''}
                            <span class="text-sm font-medium" style="color: ${queueColor};">${transaction.queueNumber}</span>
                        </div>
                    </td>
                    <td class="${middleCellClass}">
                        <div>
                            <div class="text-sm font-medium text-gray-900">${transaction.studentName}</div>
                            <div class="text-sm text-gray-500">${transaction.studentId}</div>
                        </div>
                    </td>
                    <td class="${middleCellClass}">
                        <div class="flex items-center space-x-2">
                            <i class="fas ${serviceIcon.icon} mr-2" style="color: ${serviceIcon.color};"></i>
                            <span class="text-sm text-gray-900">${transaction.serviceType}</span>
                            ${transaction.additionalServices > 0 ? `<span class="text-blue-600 font-semibold">+${transaction.additionalServices}</span>` : ''}
                        </div>
                    </td>
                    <td class="${middleCellClass}">
                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full ${
                            transaction.status === 'completed' ? 'bg-green-100 text-green-800' :
                            transaction.status === 'cancelled' ? 'bg-gray-100 text-gray-800' :
                            transaction.status === 'stalled' ? 'bg-yellow-100 text-yellow-800' :
                            transaction.status === 'skipped' ? 'bg-red-100 text-red-800' :
                            transaction.status === 'waiting' ? 'bg-blue-100 text-blue-800' :
                            'bg-purple-100 text-purple-800'
                        }">
                            ${transaction.status.charAt(0).toUpperCase() + transaction.status.slice(1)}
                        </span>
                    </td>
                    <td class="${middleCellClass}">
                        <div class="text-sm text-gray-900">
                            <div>${transaction.dateTime}</div>
                            <div class="text-gray-500">${transaction.time}</div>
                        </div>
                    </td>
                    <td class="${lastCellClass}">
                        ${transaction.waitTime || '--'}
                    </td>
                </tr>
            `;
            }).join('');
        }
        
        // Update pagination
        function updatePagination() {
            const pagination = document.getElementById('pagination');
            const paginationContainer = document.getElementById('paginationContainer');
            const showingFrom = document.getElementById('showingFrom');
            const showingTo = document.getElementById('showingTo');
            const totalResults = document.getElementById('totalResults');
            
            const startItem = (currentPage - 1) * itemsPerPage + 1;
            const endItem = Math.min(currentPage * itemsPerPage, transactions.length);
            const total = parseInt(document.getElementById('totalResults').textContent) || transactions.length;
            
            showingFrom.textContent = transactions.length > 0 ? startItem : 0;
            showingTo.textContent = endItem;
            totalResults.textContent = total;
            
            if (totalPages <= 1) {
                paginationContainer.classList.add('hidden');
                return;
            }
            
            paginationContainer.classList.remove('hidden');
            let paginationHTML = '';
            
            // Previous button
            if (currentPage > 1) {
                paginationHTML += `
                    <button onclick="changePage(${currentPage - 1})" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">
                        &lt; Previous
                    </button>
                `;
            } else {
                paginationHTML += `
                    <span class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #D1D5DB; background-color: #F9FAFB; border-color: #D1D5DB; cursor: not-allowed;">
                        &lt; Previous
                    </span>
                `;
            }
            
            // Show first page
            if (currentPage > 3) {
                paginationHTML += `
                    <button onclick="changePage(1)" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">1</button>
                `;
                if (currentPage > 4) {
                    paginationHTML += `<span class="px-2 text-sm" style="color: #687280;">...</span>`;
                }
            }
            
            // Show pages around current page
            const startPage = Math.max(1, currentPage - 1);
            const endPage = Math.min(totalPages, currentPage + 1);
            for (let i = startPage; i <= endPage; i++) {
                paginationHTML += `
                    <button onclick="changePage(${i})" class="px-3 py-2 text-sm font-medium rounded-md border" style="${i === currentPage ? 'color: #FFFFFF; background-color: #004178; border-color: #004178;' : 'color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;'}">
                        ${i}
                    </button>
                `;
            }
            
            // Show last page
            if (currentPage < totalPages - 2) {
                if (currentPage < totalPages - 3) {
                    paginationHTML += `<span class="px-2 text-sm" style="color: #687280;">...</span>`;
                }
                paginationHTML += `
                    <button onclick="changePage(${totalPages})" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">${totalPages}</button>
                `;
            }
            
            // Next button
            if (currentPage < totalPages) {
                paginationHTML += `
                    <button onclick="changePage(${currentPage + 1})" class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #687280; background-color: #F9FAFB; border-color: #D1D5DB;">
                        Next &gt;
                    </button>
                `;
            } else {
                paginationHTML += `
                    <span class="px-3 py-2 text-sm font-medium rounded-md border" style="color: #D1D5DB; background-color: #F9FAFB; border-color: #D1D5DB; cursor: not-allowed;">
                        Next &gt;
                    </span>
                `;
            }
            
            pagination.innerHTML = paginationHTML;
        }
        
        // Update export button state
        function updateExportButton() {
            const exportBtn = document.getElementById('exportBtn');
            if (transactions.length === 0) {
                exportBtn.classList.add('opacity-50', 'cursor-not-allowed');
                exportBtn.classList.remove('hover:bg-blue-800');
            } else {
                exportBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                exportBtn.classList.add('hover:bg-blue-800');
            }
        }
        
        // Setup event listeners
        function setupEventListeners() {
            document.getElementById('searchInput').addEventListener('input', debounce(handleSearch, 300));
            document.getElementById('dateRangeFilter').addEventListener('change', handleFilterChange);
            document.getElementById('statusFilter').addEventListener('change', handleFilterChange);
            document.getElementById('serviceFilter').addEventListener('change', handleFilterChange);
            document.getElementById('clearFiltersBtn').addEventListener('click', clearFilters);
            
            // Close dropdown when clicking outside
            document.addEventListener('click', function(event) {
                const dropdown = document.getElementById('exportDropdown');
                if (!dropdown.contains(event.target)) {
                    closeExportDropdown();
                }
            });
        }
        
        // Handle search
        function handleSearch(event) {
            currentFilters.search = event.target.value;
            currentPage = 1;
            loadTransactionHistory();
        }
        
        // Handle filter changes
        function handleFilterChange(event) {
            const filterType = event.target.id.replace('Filter', '');
            currentFilters[filterType] = event.target.value;
            currentPage = 1;
            loadTransactionHistory();
        }
        
        // Clear all filters
        function clearFilters() {
            document.getElementById('searchInput').value = '';
            document.getElementById('dateRangeFilter').value = '';
            document.getElementById('statusFilter').value = '';
            document.getElementById('serviceFilter').value = '';
            
            currentFilters = {
                search: '',
                dateRange: '',
                status: '',
                service: ''
            };
            
            currentPage = 1;
            loadTransactionHistory();
        }
        
        // Change page
        function changePage(page) {
            currentPage = page;
            loadTransactionHistory();
        }
        
        // Sort table
        function sortTable(column) {
            if (currentSort.column === column) {
                currentSort.direction = currentSort.direction === 'asc' ? 'desc' : 'asc';
            } else {
                currentSort.column = column;
                currentSort.direction = 'asc';
            }
            
            // Update sort icons
            document.querySelectorAll('[id^="sortIcon-"]').forEach(icon => {
                icon.className = 'fas fa-sort text-gray-400';
            });
            
            const sortIcon = document.getElementById(`sortIcon-${column}`);
            if (sortIcon) {
                sortIcon.className = currentSort.direction === 'asc' 
                    ? 'fas fa-sort-up text-gray-600' 
                    : 'fas fa-sort-down text-gray-600';
            }
            
            currentPage = 1;
            loadTransactionHistory();
        }
        
        // Map frontend column names to backend column names
        function getBackendColumnName(frontendColumn) {
            const columnMap = {
                'queueNumber': 'queue_number',
                'studentName': 'student_name',
                'status': 'status',
                'dateTime': 'created_at',
                'waitTime': 'served_at'
            };
            return columnMap[frontendColumn] || 'created_at';
        }
        
        // Toggle export dropdown
        function toggleExportDropdown(event) {
            event.preventDefault();
            event.stopPropagation();
            
            // Don't open dropdown if there are no transactions
            if (transactions.length === 0) {
                console.log('No transactions to export');
                return;
            }
            
            console.log('Export button clicked'); // Debug log
            
            const menu = document.getElementById('exportMenu');
            if (menu.classList.contains('hidden')) {
                openExportDropdown();
            } else {
                closeExportDropdown();
            }
        }
        
        // Open export dropdown
        function openExportDropdown() {
            const menu = document.getElementById('exportMenu');
            menu.classList.remove('hidden');
            console.log('Dropdown opened'); // Debug log
        }
        
        // Close export dropdown
        function closeExportDropdown() {
            const menu = document.getElementById('exportMenu');
            menu.classList.add('hidden');
            console.log('Dropdown closed'); // Debug log
        }
        
        // Export functions
        function exportToPDF() {
            if (transactions.length === 0) {
                alert('No transactions to export');
                return;
            }
            closeExportDropdown();
            exportToFormat('pdf');
        }
        
        function exportToExcel() {
            if (transactions.length === 0) {
                alert('No transactions to export');
                return;
            }
            closeExportDropdown();
            exportToFormat('excel');
        }
        
        function exportToCSV() {
            if (transactions.length === 0) {
                alert('No transactions to export');
                return;
            }
            closeExportDropdown();
            exportToFormat('csv');
        }
        
        function exportToWord() {
            if (transactions.length === 0) {
                alert('No transactions to export');
                return;
            }
            closeExportDropdown();
            exportToFormat('word');
        }
        
        function exportToFormat(format) {
            // Build export URL with current filters
            const params = new URLSearchParams();
            params.set('format', format);
            
            if (currentFilters.search) params.set('search', currentFilters.search);
            if (currentFilters.dateRange) params.set('date_range', currentFilters.dateRange);
            if (currentFilters.status) params.set('status', currentFilters.status);
            if (currentFilters.service) params.set('service', currentFilters.service);
            
            // Open export in new window
            window.location.href = 'export_history.php?' + params.toString();
        }
        
        // Debounce function for search
        function debounce(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        }
        
        // Auto-refresh data every 60 seconds
        setInterval(loadTransactionHistory, 60000);
        
        // Keep-alive function to update LastActivity
        let activityInterval = null;
        function updateActivity() {
            fetch('../keepalive.php')
                .then(response => {
                    // If unauthorized (401), user is logged out - stop the interval
                    if (response.status === 401) {
                        console.log('User logged out, stopping activity updates');
                        if (activityInterval) {
                            clearInterval(activityInterval);
                            activityInterval = null;
                        }
                        window.location.href = '../Signin.php';
                        return null;
                    }
                    return response.json();
                })
                .then(data => {
                    if (data && data.success) {
                        console.log('Activity updated');
                    } else if (data && !data.success) {
                        // If keepalive fails, stop the interval
                        if (activityInterval) {
                            clearInterval(activityInterval);
                            activityInterval = null;
                        }
                    }
                })
                .catch(error => {
                    console.error('Activity update failed:', error);
                    // On error, stop the interval
                    if (activityInterval) {
                        clearInterval(activityInterval);
                        activityInterval = null;
                    }
                });
        }
        
        // Update activity on page load
        updateActivity();
        
        // Update activity every 2 minutes (120000 ms) while user is on the page
        activityInterval = setInterval(updateActivity, 120000);
        
        // Stop interval before page unload
        window.addEventListener('beforeunload', function() {
            if (activityInterval) {
                clearInterval(activityInterval);
                activityInterval = null;
            }
        });
    </script>
</body>
</html>