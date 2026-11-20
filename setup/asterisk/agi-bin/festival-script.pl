#!/usr/bin/perl

# Los módulos de Perl que falten (no garantizados en EL10) no deben interrumpir la llamada:
# vaciar el entorno AGI, registrar en el log y volver al dialplan.
BEGIN {
    my @missing = grep { !eval "require $_; 1" } qw(Asterisk::AGI Data::UUID);
    if (@missing) {
        while (defined(my $l = <STDIN>)) { last if $l =~ /^\s*$/; }
        print STDERR "$0: missing Perl module(s): @missing\n";
        print STDOUT "VERBOSE \"$0: missing Perl module(s): @missing\" 1\n";
        exit 0;
    }
}

use Asterisk::AGI;
use File::Basename;
require Data::UUID;

$AGI = new Asterisk::AGI;

my $ug = new Data::UUID;

my $timestamp = gmtime; 
my %input = $AGI->ReadParse();
my ($text)=@ARGV;
my $hash = $ug->create_str;
my $sounddir = "/var/lib/asterisk/sounds/tts";
my $wavefile = "$sounddir/"."tts-$hash.wav";
my $t2wp= "/usr/bin/";
  
# El motor TTS (flite) puede no estar instalado (festival/flite no están
# empaquetados para EL10): registrar en el log y continuar la llamada sin audio.
unless (-x $t2wp."flite" && -d $sounddir) {
        $AGI->verbose("$0: ".$t2wp."flite or $sounddir not available, skipping TTS", 1);
        exit 0;
}

$text = '' unless defined $text;
unless (-f $wavefile) {
        my $txtfile = "$sounddir/say-text-$hash.txt";
        if (open(my $fh, '>', $txtfile)) {
                print $fh $text;
                close($fh);
                system($t2wp."flite", $txtfile, "-F", "8000", "-o", $wavefile);
                unlink($txtfile);
        }
}

if (-f $wavefile) {
        $AGI->stream_file('tts/'.basename($wavefile,".wav"));
} else {
        $AGI->verbose("$0: TTS generation failed", 1);
}

