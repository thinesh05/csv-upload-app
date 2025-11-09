<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>CSV Upload</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
    <div class="container mx-auto px-4 py-8 max-w-6xl">
        <div class="bg-white rounded-lg shadow-lg p-6 mb-6">
            <h1 class="text-3xl font-bold text-gray-800 mb-6">CSV Upload</h1>
            
            <div class="mb-8">
                <form id="uploadForm" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Select CSV File
                        </label>
                        <div class="flex items-center space-x-4">
                            <input 
                                type="file" 
                                id="csvFile" 
                                name="file" 
                                accept=".csv,.txt"
                                class="block w-full text-sm text-gray-500
                                    file:mr-4 file:py-2 file:px-4
                                    file:rounded-md file:border-0
                                    file:text-sm file:font-semibold
                                    file:bg-blue-50 file:text-blue-700
                                    hover:file:bg-blue-100
                                    cursor-pointer"
                                required
                            >
                            <button 
                                type="submit"
                                id="uploadBtn"
                                class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 
                                    focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2
                                    disabled:bg-gray-400 disabled:cursor-not-allowed transition-colors"
                            >
                                Upload
                            </button>
                        </div>
                    </div>
                    <div id="uploadMessage" class="hidden"></div>
                </form>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow-lg p-6">
            <h2 class="text-2xl font-bold text-gray-800 mb-4">Upload History</h2>
            
            <div id="loadingState" class="text-center py-8">
                <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                <p class="mt-2 text-gray-600">Loading uploads...</p>
            </div>
            
            <div id="uploadsTable" class="hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Filename
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Upload Time
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Status
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Progress
                                </th>
                            </tr>
                        </thead>
                        <tbody id="uploadsBody" class="bg-white divide-y divide-gray-200">
                        </tbody>
                    </table>
                </div>
            </div>

            <div id="emptyState" class="hidden text-center py-8">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>
                <p class="mt-2 text-gray-600">No uploads yet</p>
            </div>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        let pollInterval = null;

        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleString();
        }

        function getStatusBadge(status) {
            const badges = {
                pending: '<span class="px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800">Pending</span>',
                processing: '<span class="px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">Processing</span>',
                completed: '<span class="px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">Completed</span>',
                failed: '<span class="px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800">Failed</span>',
            };
            return badges[status] || status;
        }

        function getProgressHTML(upload) {
            if (upload.status === 'completed') {
                return `<span class="text-sm text-gray-600">${upload.processed_rows} / ${upload.total_rows} rows</span>`;
            } else if (upload.status === 'processing') {
                const percentage = upload.total_rows > 0 
                    ? Math.round((upload.processed_rows / upload.total_rows) * 100) 
                    : 0;
                return `
                    <div class="w-full">
                        <div class="flex justify-between mb-1">
                            <span class="text-xs text-gray-600">${upload.processed_rows} / ${upload.total_rows} rows</span>
                            <span class="text-xs text-gray-600">${percentage}%</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-blue-600 h-2 rounded-full transition-all duration-300" style="width: ${percentage}%"></div>
                        </div>
                    </div>
                `;
            } else if (upload.status === 'failed') {
                return `<span class="text-sm text-red-600">${upload.error_message || 'Processing failed'}</span>`;
            }
            return '<span class="text-sm text-gray-400">-</span>';
        }

        function renderUploads(uploads) {
            const tbody = document.getElementById('uploadsBody');
            const loadingState = document.getElementById('loadingState');
            const uploadsTable = document.getElementById('uploadsTable');
            const emptyState = document.getElementById('emptyState');

            loadingState.classList.add('hidden');

            if (uploads.length === 0) {
                uploadsTable.classList.add('hidden');
                emptyState.classList.remove('hidden');
                return;
            }

            emptyState.classList.add('hidden');
            uploadsTable.classList.remove('hidden');

            tbody.innerHTML = uploads.map(upload => `
                <tr>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="text-sm font-medium text-gray-900">${upload.original_filename}</div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="text-sm text-gray-500">${formatDate(upload.created_at)}</div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        ${getStatusBadge(upload.status)}
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        ${getProgressHTML(upload)}
                    </td>
                </tr>
            `).join('');
        }

        async function fetchUploads() {
            try {
                const response = await fetch('/api/uploads');
                const uploads = await response.json();
                renderUploads(uploads);
            } catch (error) {
                console.error('Error fetching uploads:', error);
            }
        }

        document.getElementById('uploadForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            
            const uploadBtn = document.getElementById('uploadBtn');
            const fileInput = document.getElementById('csvFile');
            const messageDiv = document.getElementById('uploadMessage');
            
            if (!fileInput.files[0]) {
                return;
            }

            uploadBtn.disabled = true;
            uploadBtn.textContent = 'Uploading...';
            messageDiv.classList.add('hidden');

            const formData = new FormData();
            formData.append('file', fileInput.files[0]);

            try {
                const response = await fetch('/api/uploads', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                    },
                    body: formData,
                });

                const data = await response.json();

                if (response.ok) {
                    messageDiv.className = 'p-4 bg-green-50 border border-green-200 text-green-800 rounded-md';
                    messageDiv.textContent = data.message;
                    messageDiv.classList.remove('hidden');
                    
                    fileInput.value = '';
                    fetchUploads();
                } else {
                    throw new Error(data.message || 'Upload failed');
                }
            } catch (error) {
                messageDiv.className = 'p-4 bg-red-50 border border-red-200 text-red-800 rounded-md';
                messageDiv.textContent = error.message;
                messageDiv.classList.remove('hidden');
            } finally {
                uploadBtn.disabled = false;
                uploadBtn.textContent = 'Upload';
            }
        });

        function startPolling() {
            fetchUploads();
            pollInterval = setInterval(fetchUploads, 2000);
        }

        startPolling();

        window.addEventListener('beforeunload', () => {
            if (pollInterval) {
                clearInterval(pollInterval);
            }
        });
    </script>
</body>
</html>