package net.nuke24.s46.c15010;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.math.BigInteger;
import java.nio.charset.StandardCharsets;
import java.nio.file.AtomicMoveNotSupportedException;
import java.nio.file.Files;
import java.nio.file.LinkOption;
import java.nio.file.Path;
import java.nio.file.Paths;
import java.nio.file.StandardCopyOption;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import javax.xml.stream.XMLStreamException;

public class Main {
	static final Pattern VERSION = Pattern.compile("^(\\d+)\\.(\\d+)\\.(\\d+)(?:[-.].*)?$");
	static final String USAGE =
		"Usage: java -jar s46-c15010.jar [-b] [-c] [-t] [--tag-prefix=PREFIX] X.Y.Z[-suffix]";
	static final String HELP = USAGE+"\n"+
		"  -b  Bump again to the next odd patch version with -SNAPSHOT\n"+
		"  -c  Commit each version bump\n"+
		"  -t  Tag the first commit (requires -c)\n"+
		"  --tag-prefix=PREFIX  Override the tag prefix (requires -t)\n"+
		"  --help  Show this help";
	
	static String git(Path directory, boolean captureOutput, String... args)
	throws IOException, InterruptedException {
		List<String> command = new ArrayList<String>();
		command.add("git");
		command.addAll(Arrays.asList(args));
		ProcessBuilder builder = new ProcessBuilder(command).directory(directory.toFile());
		builder.redirectError(ProcessBuilder.Redirect.INHERIT);
		Process process = builder.start();
		ByteArrayOutputStream output = new ByteArrayOutputStream();
		try( InputStream in = process.getInputStream() ) {
			byte[] buffer = new byte[4096];
			int count;
			while( (count = in.read(buffer)) != -1 ) output.write(buffer, 0, count);
		}
		if( !captureOutput ) System.out.write(output.toByteArray());
		if( process.waitFor() != 0 ) throw new IOException("Git command failed: "+command);
		return new String(output.toByteArray(), StandardCharsets.UTF_8).trim();
	}
	
	static String defaultTagPrefix(Path directory) throws IOException, InterruptedException {
		String branch = git(directory, true, "rev-parse", "--abbrev-ref", "HEAD");
		Matcher matcher = Pattern.compile("^(subtrees/[^/]+/).+").matcher(branch);
		return matcher.matches() ? matcher.group(1) : "";
	}
	
	static void replace(Path temporary, Path target) throws IOException {
		try {
			Files.move(temporary, target, StandardCopyOption.ATOMIC_MOVE, StandardCopyOption.REPLACE_EXISTING);
		} catch( AtomicMoveNotSupportedException e ) {
			Files.move(temporary, target, StandardCopyOption.REPLACE_EXISTING);
		}
	}
	
	static Path prepare(Path path, OutputStreamable contents) throws IOException {
		Path temporary = Files.createTempFile(path.getParent(), "."+path.getFileName()+".", ".tmp");
		boolean prepared = false;
		try {
			Files.copy(path, temporary, StandardCopyOption.REPLACE_EXISTING, StandardCopyOption.COPY_ATTRIBUTES);
			try( OutputStream output = Files.newOutputStream(temporary) ) {
				contents.outputTo(output);
			}
			prepared = true;
			return temporary;
		} finally {
			if( !prepared ) Files.deleteIfExists(temporary);
		}
	}
	
	static POMXML readPom(Path path) throws IOException, XMLStreamException {
		try( InputStream in = Files.newInputStream(path) ) {
			return POMXML.from(in);
		} catch( XMLStreamException e ) {
			throw new XMLStreamException("Error parsing "+path+": "+e.getMessage(), e);
		}
	}
	
	static List<String> applyVersion(Path directory, String version) throws IOException, XMLStreamException {
		Path pomPath = directory.resolve("pom.xml");
		Path aggregatePath = directory.resolve("pomAggregate.xml");
		if( !Files.isRegularFile(pomPath, LinkOption.NOFOLLOW_LINKS) ) {
			throw new IOException("Not a regular file: "+pomPath);
		}
		boolean hasAggregate = Files.exists(aggregatePath, LinkOption.NOFOLLOW_LINKS);
		if( hasAggregate && !Files.isRegularFile(aggregatePath, LinkOption.NOFOLLOW_LINKS) ) {
			throw new IOException("Not a regular file: "+aggregatePath);
		}
		POMXML pom = readPom(pomPath);
		OutputStreamable pomContents = pom.serializeWithVersion(version, null);
		OutputStreamable aggregateContents = hasAggregate ?
			readPom(aggregatePath).serializeWithVersion(version, pom.coordinates()) : null;
		Path pomTemporary = null, aggregateTemporary = null;
		try {
			pomTemporary = prepare(pomPath, pomContents);
			if( hasAggregate ) aggregateTemporary = prepare(aggregatePath, aggregateContents);
			replace(pomTemporary, pomPath);
			if( hasAggregate ) replace(aggregateTemporary, aggregatePath);
		} finally {
			if( pomTemporary != null ) Files.deleteIfExists(pomTemporary);
			if( aggregateTemporary != null ) Files.deleteIfExists(aggregateTemporary);
		}
		List<String> paths = new ArrayList<String>();
		paths.add("pom.xml");
		if( hasAggregate ) paths.add("pomAggregate.xml");
		return paths;
	}
	
	static void commit(Path directory, String version, List<String> paths)
	throws IOException, InterruptedException {
		List<String> args = new ArrayList<String>();
		args.addAll(Arrays.asList("commit", "-m", "Bump version to "+version, "--"));
		args.addAll(paths);
		git(directory, false, args.toArray(new String[args.size()]));
	}
	
	static void run(Path directory, String[] args)
	throws IOException, XMLStreamException, InterruptedException {
		boolean bumpAgain = false, commit = false, tag = false, positionalOnly = false;
		String version = null, tagPrefix = null;
		for( String arg : args ) {
			if( !positionalOnly && "--".equals(arg) ) {
				positionalOnly = true;
			} else if( !positionalOnly && "--help".equals(arg) ) {
				System.out.println(HELP);
				return;
			} else if( !positionalOnly && arg.startsWith("--tag-prefix=") ) {
				if( tagPrefix != null ) throw new IllegalArgumentException("Repeated --tag-prefix");
				tagPrefix = arg.substring("--tag-prefix=".length());
			} else if( !positionalOnly && arg.startsWith("-") && !arg.startsWith("--") && arg.length() > 1 ) {
				for( int i=1; i<arg.length(); ++i ) {
					switch( arg.charAt(i) ) {
					case 'b': bumpAgain = true; break;
					case 'c': commit = true; break;
					case 't': tag = true; break;
					default: throw new IllegalArgumentException("Unrecognized option: -"+arg.charAt(i));
					}
				}
			} else if( arg.startsWith("-") || version != null ) {
				throw new IllegalArgumentException("Unexpected argument: "+arg);
			} else {
				version = arg;
			}
		}
		if( version == null ) throw new IllegalArgumentException(USAGE);
		Matcher matcher = VERSION.matcher(version);
		if( !matcher.matches() ) throw new IllegalArgumentException("Invalid version: "+version);
		if( tag && !commit ) throw new IllegalArgumentException("-t requires -c");
		if( tagPrefix != null && !tag ) throw new IllegalArgumentException("--tag-prefix requires -t");
		String nextVersion = null;
		if( bumpAgain ) {
			BigInteger patch = new BigInteger(matcher.group(3));
			if( patch.testBit(0) ) throw new IllegalArgumentException("-b requires an even patch number");
			nextVersion = matcher.group(1)+"."+matcher.group(2)+"."+
				patch.add(BigInteger.ONE)+"-SNAPSHOT";
		}
		if( tag ) {
			if( tagPrefix == null ) tagPrefix = defaultTagPrefix(directory);
			git(directory, false, "check-ref-format", "refs/tags/"+tagPrefix+version);
			if( !git(directory, true, "tag", "--list", tagPrefix+version).isEmpty() ) {
				throw new IllegalArgumentException("Tag already exists: "+tagPrefix+version);
			}
		}
		List<String> paths = applyVersion(directory, version);
		if( commit ) commit(directory, version, paths);
		if( tag ) git(directory, false, "tag", tagPrefix+version);
		if( bumpAgain ) {
			paths = applyVersion(directory, nextVersion);
			if( commit ) commit(directory, nextVersion, paths);
		}
	}
	
	public static void main(String[] args) {
		try {
			run(Paths.get("").toAbsolutePath().normalize(), args);
		} catch( IOException | XMLStreamException | IllegalArgumentException e ) {
			System.err.println("Error: "+e.getMessage());
			System.exit(1);
		} catch( InterruptedException e ) {
			Thread.currentThread().interrupt();
			System.err.println("Error: interrupted");
			System.exit(1);
		}
	}
}
