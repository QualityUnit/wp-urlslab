/**
 * Webpack main configuration file
 */

const path = require('path');
const CopyWebpackPlugin = require('copy-webpack-plugin');
const MiniCssExtractPlugin = require('mini-css-extract-plugin');
const { CleanWebpackPlugin } = require('clean-webpack-plugin');

assetsFolder = 'assets';
buildFolder = 'public/build';

module.exports = {
  entry: {
      main: [
      './'+assetsFolder+'/scss/urlslab_related_resources.scss',
      './'+assetsFolder+'/scss/urlslab_youtube_loader_plain.scss',
      './'+assetsFolder+'/scss/urlslab_youtube_loader_decorated.scss',
      './'+assetsFolder+'/scss/urlslab_faq.scss',
      './'+assetsFolder+'/scss/urlslab_notifications.scss',
      ],
      'urlslab-lazyload':'./'+assetsFolder+'/js/urlslab-lazyload.js',
      'urlslab-notifications':'./'+assetsFolder+'/js/urlslab-notifications.js',
  },
  output: {
    filename: 'js/[name].js',
    path: path.resolve(__dirname, buildFolder),
    publicPath: '/'
  },
  context: __dirname,
  module: {
    rules: [
      {
        test: /\.((c|sa|sc)ss)$/i,
        use: [
          MiniCssExtractPlugin.loader,
          'css-loader',
          'postcss-loader',
          'sass-loader',
        ],
      },
      {
        test: /\.(png|gif|jpg|jpeg|svg)$/,
        type: 'asset',
        generator: { filename: 'images/[name][ext]' },
        parser: { dataUrlCondition: { maxSize: 8192 } },
      },
      {
        test: /\.js$/,
        exclude: /node_modules/,
        use: ['babel-loader'],
      },
      {
        test: /\.(ttf|woff|woff2)$/,
        type: 'asset',
        generator: { filename: 'fonts/[name][ext]' },
        parser: { dataUrlCondition: { maxSize: 8192 } },
      },
    ],
  },
  optimization: {
    splitChunks: {
      cacheGroups: {
        // every scss file from the main entry has its own css file
        default: false,
        defaultVendors: false,
        styles: {
          type: 'css/mini-extract',
          name: ( module ) => path.basename( module.identifier().split( '!' ).pop().split( '|' )[0], '.scss' ),
          chunks: 'all',
          enforce: true,
        },
      },
    },
  },
  plugins: [
    new MiniCssExtractPlugin({ filename: 'css/[name].css' }),
    new CleanWebpackPlugin({
      // dry: true,
      verbose: true,
      protectWebpackAssets: false,
    }),
    new CopyWebpackPlugin({
        patterns: [
          {
            from: path.resolve(__dirname, assetsFolder, 'images'),
            to: path.resolve(__dirname, buildFolder, 'images/[name].[ext]'),
            toType: 'template',
            globOptions: {
              dot: true,
              ignore: '**/svg-icons/*.svg',
            },
          },
          // {
          //   from: path.resolve(__dirname, assetsFolder, 'fonts'),
          //   to: path.resolve(__dirname, buildFolder, 'fonts/[path][name].[ext]'),
          //   toType: 'template',
          // },
        ],
      }),
  ],
};
