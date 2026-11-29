const { CleanWebpackPlugin } = require("clean-webpack-plugin");
const HTMLWebpackPlugin = require("html-webpack-plugin");
const CopyWebpackPlugin = require("copy-webpack-plugin");
const { merge } = require("webpack-merge");
const loadPreset = require("./presets/loadPreset");

module.exports = function (env, paths) {
  const { mode = "production" } = env || {};

  // Use the app's own webpack instance so that built-in plugins match the compiler run by webpack-cli
  const webpack = require(require.resolve("webpack", { paths: [paths.nodeModulesPath] }));
  return merge(
    {
      mode,
      entry: `${paths.srcPath}/index.js`,
      output: {
        path: paths.distPath,
        filename: "[name].bundle.js",
        publicPath: "/",
      },
      module: {
        rules: [
          {
            test: /\.js$/,
            use: [{ loader: "babel-loader", options: { envName: mode } }],
            exclude: paths.nodeModulesPath,
          },
          // Images: Copy image files to build folder
          { test: /\.(?:ico|gif|png|jpg|jpeg)$/i, type: "asset/resource" },

          // Fonts and SVGs: Inline files
          { test: /\.(woff(2)?|eot|ttf|otf|svg|)$/, type: "asset/inline" },
        ],
      },
      resolve: {
        modules: [paths.srcPath, paths.nodeModulesPath],
        extensions: [".js", ".jsx", ".json"],
      },
      plugins: [
        // If building for production, delete all files in dist folder before rebuilding
        mode === 'production' ? new CleanWebpackPlugin() : () => {},

        // Copies files from target to destination folder
        new CopyWebpackPlugin({
          patterns: [
            {
              from: paths.publicPath,
              to: "assets",
              globOptions: {
                ignore: ["*.DS_Store"],
              },
              noErrorOnMissing: true,
            },
          ],
        }),
        /*new HTMLWebpackPlugin({
          template: `${paths.publicPath}/index.html`,
        }),
         */
        new webpack.ProgressPlugin(),
        new webpack.ProvidePlugin({
          "React": "react",
        })
      ],
    },
    require(`./webpack.${mode}.js`)(paths),
    loadPreset(env)
  );
};
