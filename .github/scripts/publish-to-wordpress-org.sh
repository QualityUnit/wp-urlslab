#!/bin/bash
# Inspired by Elementor Releasing Pipeline https://github.com/elementor/elementor

set -eo pipefail

if [[ -z "$SVN_USERNAME" ]]; then
	echo "Set the SVN_USERNAME secret"
	exit 1
fi

if [[ -z "$SVN_PASSWORD" ]]; then
	echo "Set the SVN_PASSWORD secret"
	exit 1
fi

if [[ -z "$PLUGIN_VERSION" ]]; then
	echo "Set the PLUGIN_VERSION env var"
	exit 1
fi

echo "Publish version: ${PLUGIN_VERSION}"

URLSLAB_PATH="$GITHUB_WORKSPACE/urlslab"
SVN_PATH="$GITHUB_WORKSPACE/svn"

cd $URLSLAB_PATH
mkdir -p $SVN_PATH
cd $SVN_PATH

echo "Checkout from SVN"
svn co https://plugins.svn.wordpress.org/urlslab/trunk

echo "Clean trunk folder"
cd $SVN_PATH/trunk
find . -maxdepth 1 -not -name ".svn" -not -name "." -not -name ".." -exec rm -rf {} +

echo "Copy files"
rsync -ah --progress $URLSLAB_PATH/* $SVN_PATH/trunk

echo "Preparing files"
cd $SVN_PATH/trunk

echo "svn delete"
svn status | grep -v '^.[ \t]*\\..*' | { grep '^!' || true; } | awk '{print $2}' | xargs -r svn delete;

echo "svn add"
svn status | grep -v '^.[ \t]*\\..*' | { grep '^?' || true; } | awk '{print $2}' | xargs -r svn add;

svn status

# WordPress.org times out on commits with thousands of files, so trunk is updated in batches.
# readme.txt goes last: users keep getting the previous stable tag until everything else is in.
# If a batch fails, run the deployment again: it continues with what is still missing in trunk.
SVN_BATCH_SIZE="${SVN_BATCH_SIZE:-300}"
BATCH_DIR="$(mktemp -d)"

commit_batches() {
	local label="$1" list="$2" batch
	shift 2
	[[ -s "$list" ]] || return 0
	rm -f "$BATCH_DIR"/batch.*
	split -l "$SVN_BATCH_SIZE" -a 4 "$list" "$BATCH_DIR/batch."
	for batch in "$BATCH_DIR"/batch.*; do
		echo "Commit ${label}: $(wc -l < "$batch") paths"
		svn ci "$@" --targets "$batch" -m "Upload v${PLUGIN_VERSION} (${label})" --quiet --no-auth-cache --non-interactive --username "$SVN_USERNAME" --password "$SVN_PASSWORD"
	done
}

echo "Commit files to trunk"
# Status letter is in column 1, the path starts in column 9. A trailing @ keeps SVN from parsing @ in names.
svn status > "$BATCH_DIR/status"
: > "$BATCH_DIR/dirs"
: > "$BATCH_DIR/files"
: > "$BATCH_DIR/readme"
: > "$BATCH_DIR/deleted"
removed=""
while IFS= read -r line; do
	path="${line:8}"
	case "${line:0:1}" in
		D)
			# Removing a directory removes its content, so only the top one is listed.
			if [[ -z "$removed" || "$path" != "$removed"/* ]]; then
				removed="$path"
				echo "${path}@" >> "$BATCH_DIR/deleted"
			fi
			;;
		A | M)
			if [[ -d "$path" ]]; then
				echo "${path}@" >> "$BATCH_DIR/dirs"
			elif [[ "$path" == "readme.txt" ]]; then
				echo "${path}@" >> "$BATCH_DIR/readme"
			else
				echo "${path}@" >> "$BATCH_DIR/files"
			fi
			;;
		"?" | X) ;;
		*)
			echo "Unexpected SVN status: $line"
			exit 1
			;;
	esac
done < "$BATCH_DIR/status"

# Sorted, so a parent directory is always committed before its children.
LC_ALL=C sort -o "$BATCH_DIR/dirs" "$BATCH_DIR/dirs"
commit_batches "directories" "$BATCH_DIR/dirs" --depth empty
commit_batches "files" "$BATCH_DIR/files" --depth empty
commit_batches "removed files" "$BATCH_DIR/deleted"
commit_batches "readme" "$BATCH_DIR/readme" --depth empty

if svn status | grep -v '^?' | grep -q .; then
	echo "Some changes were not committed:"
	svn status | head -20
	exit 1
fi

echo "Copy files from trunk to tag ${PLUGIN_VERSION}"
svn cp https://plugins.svn.wordpress.org/urlslab/trunk https://plugins.svn.wordpress.org/urlslab/tags/${PLUGIN_VERSION} --message "Tagged ${PLUGIN_VERSION}" --no-auth-cache --non-interactive  --username "$SVN_USERNAME" --password "$SVN_PASSWORD"
svn update

echo "Remove the SVN folder from the workspace (for multiple releases in the same Action)"
rm -rf $SVN_PATH

echo "Back to the workspace root"
cd $GITHUB_WORKSPACE
