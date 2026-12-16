import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// Cấu hình Vite độc lập dành riêng cho Vercel SPA (không phụ thuộc runtime PHP/Laravel)
export default defineConfig({
    plugins: [
        react(),
        tailwindcss(),
    ],
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        rollupOptions: {
            output: {
                manualChunks(id) {
                    const normalized = id.replace(/\\/g, '/');
                    if (normalized.includes('/node_modules/')) {
                        if (normalized.includes('/node_modules/lucide-react/')) {
                            return 'vendor-icons';
                        }
                        if (
                            normalized.includes('/node_modules/framer-motion/') ||
                            normalized.includes('/node_modules/motion-dom/') ||
                            normalized.includes('/node_modules/motion-utils/')
                        ) {
                            return 'vendor-motion';
                        }
                        if (normalized.includes('/node_modules/leaflet/')) {
                            return 'vendor-maps';
                        }
                        if (
                            normalized.includes('/node_modules/react/') ||
                            normalized.includes('/node_modules/react-dom/') ||
                            normalized.includes('/node_modules/scheduler/')
                        ) {
                            return 'vendor-react';
                        }
                    }
                },
            },
        },
        chunkSizeWarningLimit: 600,
    },
});
