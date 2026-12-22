import vue from "@vitejs/plugin-vue";
import { resolve } from "node:path";
import { defineConfig } from "vite";

// Nova 5 provides Vue, its mixins and its UI components at runtime as globals
// (the same externals as laravel/nova-devtool), so they are not bundled.
export default defineConfig({
    plugins: [vue()],

    define: {
        "process.env.NODE_ENV": JSON.stringify("production"),
    },

    resolve: {
        extensions: [".js", ".vue", ".json"],
    },

    build: {
        outDir: resolve(import.meta.dirname, "dist"),
        emptyOutDir: true,
        target: "es2022",
        minify: true,
        lib: {
            entry: resolve(import.meta.dirname, "resources/js/field.js"),
            name: "NovaJsonField",
            formats: ["umd"],
            fileName: () => "js/field.js",
        },
        rollupOptions: {
            external: ["vue", "laravel-nova", "laravel-nova-ui"],
            output: {
                globals: {
                    vue: "Vue",
                    "laravel-nova": "LaravelNova",
                    "laravel-nova-ui": "LaravelNovaUi",
                },
            },
        },
    },
});
