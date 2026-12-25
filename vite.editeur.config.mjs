// Builds the page editor (src/editeur-pages) into editeur/public/pages/, where editeur/public/pages.php loads it.
// Run by scripts/vendor-editeur.sh; the output is not versioned (.gitignore).
import { defineConfig } from "vite";

export default defineConfig({
  publicDir: false,
  base: "./",
  define: { "process.env.NODE_ENV": JSON.stringify("production") },
  build: {
    outDir: "editeur/public/pages",
    emptyOutDir: true,
    sourcemap: false,
    // One script and one stylesheet with fixed names (pages.php names them); fonts keep a hashed name.
    rollupOptions: {
      input: "src/editeur-pages/main.tsx",
      output: {
        entryFileNames: "editeur.js",
        assetFileNames: (a) => (a.names?.[0]?.endsWith(".css") ? "editeur.css" : "[name]-[hash][extname]"),
        // No lazy chunks: they import "../editeur.js" while pages.php loads "editeur.js?v=…", a second copy of the
        // editor that starts again from the saved page and drops the work in progress.
        codeSplitting: false,
      },
    },
    chunkSizeWarningLimit: 4000,
  },
});
